<?php
declare(strict_types=1);
namespace Exqpay\Security\Mfa;

use RuntimeException;

final class MfaCipherFactory
{
    public static function fromEnvironment(): SecretCipher
    {
        $encoded = getenv('MFA_ENCRYPTION_KEY');
        if (!is_string($encoded) || $encoded === '') {
            throw new RuntimeException('MFA_ENCRYPTION_KEY is required.');
        }
        $key = base64_decode($encoded, true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('MFA_ENCRYPTION_KEY must be base64-encoded 32-byte key material.');
        }
        return new SecretCipher($key);
    }
}
