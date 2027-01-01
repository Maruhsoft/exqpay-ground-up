<?php
declare(strict_types=1);
namespace Exqpay\Security\Mfa;
final class RecoveryCodes {
 /** @return list<string> Plaintext codes; display once and persist only hashes. */
 public static function generate(int $count = 10): array {
  if ($count < 1 || $count > 20) throw new \InvalidArgumentException('Invalid recovery-code count.');
  $codes=[]; for($i=0;$i<$count;$i++) $codes[]=strtoupper(bin2hex(random_bytes(5)));
  return $codes;
 }
 public static function hash(string $code): string { return password_hash(strtoupper(trim($code)), PASSWORD_DEFAULT); }
 public static function matches(string $code, string $hash): bool { return password_verify(strtoupper(trim($code)), $hash); }
}
