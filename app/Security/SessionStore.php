<?php
declare(strict_types=1);
namespace Exqpay\Security;
use PDO;
final class SessionStore {
 public function __construct(private PDO $db) {}
 public function create(Principal $principal,string $token,\DateTimeImmutable $expiresAt,?string $ip=null,?string $userAgent=null,?\DateTimeImmutable $mfaVerifiedAt=null):void {
  [$table,$owner]=$this->scope($principal->type);
  $stmt=$this->db->prepare("INSERT INTO {$table} ({$owner},token_hash,ip_address,user_agent_hash,mfa_verified_at,last_seen_at,expires_at,created_at) VALUES (:owner,:hash,:ip,:ua,:mfa,UTC_TIMESTAMP(6),:expires,UTC_TIMESTAMP(6))");
  $stmt->bindValue(':owner',$principal->id,PDO::PARAM_INT);$stmt->bindValue(':hash',SessionToken::hash($token),PDO::PARAM_LOB);
  $packed=$ip!==null?inet_pton($ip):null;$stmt->bindValue(':ip',$packed,$packed!==null?PDO::PARAM_LOB:PDO::PARAM_NULL);
  $ua=$userAgent!==null?hash('sha256',$userAgent,true):null;$stmt->bindValue(':ua',$ua,$ua!==null?PDO::PARAM_LOB:PDO::PARAM_NULL);
  $mfa=$mfaVerifiedAt?->format('Y-m-d H:i:s.u');$stmt->bindValue(':mfa',$mfa,$mfa!==null?PDO::PARAM_STR:PDO::PARAM_NULL);
  $stmt->bindValue(':expires',$expiresAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u'));$stmt->execute();
 }
 public function resolve(string $type,string $token):?Principal {
  [$table,$owner]=$this->scope($type);$hash=SessionToken::hash($token);
  $stmt=$this->db->prepare("SELECT {$owner} FROM {$table} WHERE token_hash=:hash AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP(6) LIMIT 1");
  $stmt->bindValue(':hash',$hash,PDO::PARAM_LOB);$stmt->execute();$id=$stmt->fetchColumn();if($id===false)return null;
  $touch=$this->db->prepare("UPDATE {$table} SET last_seen_at=UTC_TIMESTAMP(6) WHERE token_hash=:hash AND revoked_at IS NULL");$touch->bindValue(':hash',$hash,PDO::PARAM_LOB);$touch->execute();
  return new Principal($type,(int)$id);
 }
 public function revoke(string $type,string $token):void {
  [$table]=$this->scope($type);$stmt=$this->db->prepare("UPDATE {$table} SET revoked_at=UTC_TIMESTAMP(6) WHERE token_hash=:hash AND revoked_at IS NULL");$stmt->bindValue(':hash',SessionToken::hash($token),PDO::PARAM_LOB);$stmt->execute();
 }
 private function scope(string $type):array {return match($type){'customer'=>['customer_sessions','customer_id'],'admin'=>['admin_sessions','admin_id'],default=>throw new \InvalidArgumentException('Unknown principal type.')};}
}
