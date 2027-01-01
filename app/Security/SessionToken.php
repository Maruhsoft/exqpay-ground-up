<?php
declare(strict_types=1);
namespace Exqpay\Security;
final class SessionToken {
 public static function issue(): string { return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='); }
 public static function hash(string $token): string {
  if (strlen($token) < 40 || strlen($token) > 128) throw new \InvalidArgumentException('Invalid session token.');
  return hash('sha256', $token, true);
 }
}
