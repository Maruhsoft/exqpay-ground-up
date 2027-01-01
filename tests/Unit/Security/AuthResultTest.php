<?php
declare(strict_types=1);
namespace Exqpay\Tests\Unit\Security;

use Exqpay\Security\Auth\AuthResult;
use PHPUnit\Framework\TestCase;

final class AuthResultTest extends TestCase
{
    public function testMfaChallengeDoesNotExposeAnAuthenticatedSession(): void
    {
        $result = AuthResult::mfaRequired('opaque-challenge-token');

        self::assertSame('mfa_required', $result->status);
        self::assertNull($result->sessionToken);
        self::assertSame('opaque-challenge-token', $result->challengeToken);
    }

    public function testAuthenticatedResultCarriesSessionExpiry(): void
    {
        $expires = new \DateTimeImmutable('+1 hour');
        $result = AuthResult::authenticated('opaque-session-token', $expires);

        self::assertSame('authenticated', $result->status);
        self::assertSame('opaque-session-token', $result->sessionToken);
        self::assertSame($expires, $result->expiresAt);
    }
}
