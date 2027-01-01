<?php
declare(strict_types=1);
namespace Exqpay\Security;

use PDO;
use JsonException;

final class SecurityEventLogger
{
    public function __construct(private PDO $db) {}

    /** @param array<string,mixed> $metadata */
    public function record(
        string $eventCode,
        ?Principal $principal = null,
        array $metadata = [],
        ?string $correlationId = null,
        ?string $ip = null
    ): void {
        if (!preg_match('/^[a-z][a-z0-9_.-]{2,99}$/D', $eventCode)) {
            throw new \InvalidArgumentException('Invalid security event code.');
        }
        $type = $principal?->type ?? 'system';
        $id = $principal?->id;
        $packedIp = $ip !== null ? @inet_pton($ip) : false;
        $json = $metadata === [] ? null : json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $statement = $this->db->prepare(
            'INSERT INTO security_events (principal_type,principal_id,event_code,correlation_id,metadata,ip_address,created_at)
             VALUES (:type,:id,:event,:correlation,:metadata,:ip,UTC_TIMESTAMP(6))'
        );
        $statement->bindValue(':type', $type);
        $statement->bindValue(':id', $id, $id === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $statement->bindValue(':event', $eventCode);
        $statement->bindValue(':correlation', $correlationId, $correlationId === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $statement->bindValue(':metadata', $json, $json === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $statement->bindValue(':ip', $packedIp === false ? null : $packedIp, $packedIp === false ? PDO::PARAM_NULL : PDO::PARAM_LOB);
        $statement->execute();
    }
}
