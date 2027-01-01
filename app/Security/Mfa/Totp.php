<?php
declare(strict_types=1);
namespace Exqpay\Security\Mfa;
final class Totp {
 public static function generateSecret(int $bytes = 20): string {
  if ($bytes < 16 || $bytes > 64) throw new \InvalidArgumentException('Invalid secret length.');
  return self::base32Encode(random_bytes($bytes));
 }
 public static function verify(string $secret, string $code, ?int $timestamp = null, int $window = 1, ?int $lastAcceptedStep = null): ?int {
  if (!preg_match('/^[0-9]{6}$/D', $code) || $window < 0 || $window > 2) return null;
  $step = intdiv($timestamp ?? time(), 30);
  for ($offset = -$window; $offset <= $window; $offset++) {
   $candidate = $step + $offset;
   if ($candidate < 0 || ($lastAcceptedStep !== null && $candidate <= $lastAcceptedStep)) continue;
   if (hash_equals(self::code($secret, $candidate), $code)) return $candidate;
  }
  return null;
 }
 public static function provisioningUri(string $secret, string $account, string $issuer = 'Exqpay'): string {
  $label = rawurlencode($issuer . ':' . $account);
  return 'otpauth://totp/' . $label . '?secret=' . rawurlencode($secret) . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
 }
 private static function code(string $secret, int $step): string {
  $key = self::base32Decode($secret);
  $hash = hash_hmac('sha1', pack('N2', intdiv($step, 0x100000000), $step & 0xffffffff), $key, true);
  $offset = ord($hash[19]) & 0x0f;
  $binary = ((ord($hash[$offset]) & 0x7f) << 24) | (ord($hash[$offset+1]) << 16) | (ord($hash[$offset+2]) << 8) | ord($hash[$offset+3]);
  return str_pad((string)($binary % 1000000), 6, '0', STR_PAD_LEFT);
 }
 private static function base32Encode(string $data): string {
  $alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits=0; $value=0; $out='';
  foreach (str_split($data) as $char) { $value=($value<<8)|ord($char); $bits+=8; while($bits>=5){$bits-=5;$out.=$alphabet[($value>>$bits)&31];} }
  if($bits>0)$out.=$alphabet[($value<<(5-$bits))&31]; return $out;
 }
 private static function base32Decode(string $data): string {
  $alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $data=strtoupper(rtrim($data,'='));
  if($data==='' || !preg_match('/^[A-Z2-7]+$/D',$data)) throw new \InvalidArgumentException('Invalid TOTP secret.');
  $bits=0;$value=0;$out='';
  foreach(str_split($data) as $char){$value=($value<<5)|strpos($alphabet,$char);$bits+=5;if($bits>=8){$bits-=8;$out.=chr(($value>>$bits)&255);}}
  return $out;
 }
}
