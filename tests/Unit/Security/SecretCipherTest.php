<?php
declare(strict_types=1);
namespace Exqpay\Tests\Unit\Security;

use Exqpay\Security\Mfa\SecretCipher;
use PHPUnit\Framework\TestCase;

final class SecretCipherTest extends TestCase
{
    public function testCipherRoundTripsAndAuthenticatesCiphertext(): void
    {
        $cipher = new SecretCipher(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
        $encrypted = $cipher->encrypt('totp-secret-value');

        self::assertNotSame('totp-secret-value', $encrypted);
        self::assertSame('totp-secret-value', $cipher->decrypt($encrypted));

        $encrypted[strlen($encrypted) - 1] = chr(ord($encrypted[strlen($encrypted) - 1]) ^ 1);
        $this->expectException(\UnexpectedValueException::class);
        $cipher->decrypt($encrypted);
    }
}
