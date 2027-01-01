<?php
declare(strict_types=1);
namespace Exqpay\Security;
final readonly class Principal {
 public function __construct(public string $type, public int $id, public array $roles = []) {
  if (!in_array($type, ['customer','admin'], true) || $id < 1) throw new \InvalidArgumentException('Invalid principal.');
 }
}
