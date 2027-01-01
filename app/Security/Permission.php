<?php
declare(strict_types=1);
namespace Exqpay\Security;
interface PermissionRepository { /** @return list<string> */ public function permissionsForAdmin(int $adminId): array; }
final class Permission {
 public function __construct(private PermissionRepository $repository) {}
 public function allows(Principal $principal, string $permission): bool {
  if ($principal->type !== 'admin' || $permission === '') return false;
  return in_array($permission, $this->repository->permissionsForAdmin($principal->id), true);
 }
 public function require(Principal $principal, string $permission): void {
  if (!$this->allows($principal, $permission)) throw new \DomainException('Permission denied.');
 }
}
