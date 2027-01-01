<?php
declare(strict_types=1);
namespace Exqpay\Tests\Unit\Http;
use Exqpay\Http\Request;
use PHPUnit\Framework\TestCase;
final class RequestQueryTest extends TestCase
{
    public function testFromValuesPreservesExplicitQueryParameters(): void
    {
        $request=Request::fromValues('GET','/oauth/callback',[], '', null, ['code'=>'abc','state'=>'xyz']);
        self::assertSame('abc',$request->query['code']);
        self::assertSame('xyz',$request->query['state']);
    }
}
