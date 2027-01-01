<?php
declare(strict_types=1);
namespace Exqpay\Security;
use PDO;
final class PdoPermissionRepository implements PermissionRepository {
 public function __construct(private PDO $db) {}
 public function permissionsForAdmin(int $adminId):array {
  $stmt=$this->db->prepare('SELECT DISTINCT p.code FROM permissions p INNER JOIN role_permissions rp ON rp.permission_id=p.id INNER JOIN admin_role_assignments ara ON ara.role_id=rp.role_id INNER JOIN admins a ON a.id=ara.admin_id WHERE a.id=:id AND a.status=\'active\' ORDER BY p.code');
  $stmt->execute(['id'=>$adminId]);return array_map('strval',$stmt->fetchAll(PDO::FETCH_COLUMN));
 }
}
