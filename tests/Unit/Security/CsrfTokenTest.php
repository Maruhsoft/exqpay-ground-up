<?php
declare(strict_types=1);
namespace Exqpay\Tests\Unit\Security;

use Exqpay\Security\CsrfToken;
use PHPUnit\Framework\TestCase;

final class CsrfTokenTest extends TestCase
{
    public function testIssuedTokensAreRandomAndMatchOnlyTheirOwnValue(): void
    {
        $first = CsrfToken::issue();
        $second = CsrfToken::issue();

        self::assertNotSame($first, $second);
        self::assertTrue(CsrfToken::matches($first, $first));
        self::assertFalse(CsrfToken::matches($first, $second));
        self::assertFalse(CsrfToken::matches(null, $first));
        self::assertFalse(CsrfToken::matches($first, null));
    }
}
