<?php
declare(strict_types=1);
namespace Exqpay\Tests\Unit\Security;

use Exqpay\Security\SessionToken;
use PHPUnit\Framework\TestCase;

final class SessionTokenTest extends TestCase
{
    public function testIssuedTokensAreOpaqueAndHashToFixedLengthBinaryDigest(): void
    {
        $token = SessionToken::issue();
        self::assertGreaterThanOrEqual(40, strlen($token));
        self::assertSame(32, strlen(SessionToken::hash($token)));
        self::assertNotSame($token, SessionToken::hash($token));
    }

    public function testRejectsMalformedTokens(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SessionToken::hash('short');
    }
}
