<?php
declare(strict_types=1);
namespace Exqpay\Security\Mfa;
final class SecretCipher {
 public function __construct(private string $key) {if(strlen($key)!==SODIUM_CRYPTO_SECRETBOX_KEYBYTES)throw new \InvalidArgumentException('MFA encryption key must be 32 bytes.');}
 public function encrypt(string $plaintext):string {$nonce=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);return $nonce.sodium_crypto_secretbox($plaintext,$nonce,$this->key);}
 public function decrypt(string $ciphertext):string {
  if(strlen($ciphertext)<=SODIUM_CRYPTO_SECRETBOX_NONCEBYTES)throw new \UnexpectedValueException('Invalid encrypted MFA secret.');
  $nonce=substr($ciphertext,0,SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);$plain=sodium_crypto_secretbox_open(substr($ciphertext,SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),$nonce,$this->key);
  if($plain===false)throw new \UnexpectedValueException('MFA secret authentication failed.');return $plain;
 }
}
