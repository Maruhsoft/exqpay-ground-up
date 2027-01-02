<?php
declare(strict_types=1);
namespace Exqpay\Compliance;
use PDO;
use RuntimeException;
final class KycDocumentLifecycle
{
    public function __construct(private PDO $db,private PrivateDocumentStorage $storage){}
    /** Deletes only documents whose submission is terminal and beyond the configured retention period. */
    public function purgeExpired(int $retentionDays,int $limit=100):array
    {
        if($retentionDays<30||$retentionDays>3650) throw new RuntimeException('KYC retention must be between 30 and 3650 days.');
        $limit=max(1,min(500,$limit));
        $q=$this->db->prepare("SELECT d.id,d.submission_id,d.storage_key FROM customer_kyc_documents d JOIN customer_kyc_submissions s ON s.id=d.submission_id WHERE d.deleted_at IS NULL AND s.status IN ('approved','rejected','superseded') AND COALESCE(s.reviewed_at,s.submitted_at)<DATE_SUB(UTC_TIMESTAMP(6),INTERVAL :days DAY) ORDER BY d.id LIMIT {$limit}");
        $q->bindValue(':days',$retentionDays,PDO::PARAM_INT);$q->execute();$items=$q->fetchAll(PDO::FETCH_ASSOC);
        $deleted=0;$failed=0;
        foreach($items as $item){
            try{
                $this->storage->delete((string)$item['storage_key']);
                $this->db->beginTransaction();
                $u=$this->db->prepare('UPDATE customer_kyc_documents SET deleted_at=UTC_TIMESTAMP(6) WHERE id=:id AND deleted_at IS NULL');$u->execute(['id'=>$item['id']]);
                if($u->rowCount()===1){
                    $this->db->prepare("INSERT INTO kyc_document_lifecycle_events(document_id,submission_id,event_type,reason,created_at) VALUES(:document,:submission,'retention_deleted','Retention period elapsed',UTC_TIMESTAMP(6))")->execute(['document'=>$item['id'],'submission'=>$item['submission_id']]);
                    $deleted++;
                }
                $this->db->commit();
            }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();$failed++;error_log('[exqpay] KYC retention item '.$item['id'].' failed: '.$e->getMessage());}
        }
        return ['examined'=>count($items),'deleted'=>$deleted,'failed'=>$failed,'retention_days'=>$retentionDays];
    }
}
