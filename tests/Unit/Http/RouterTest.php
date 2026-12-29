<?php

declare(strict_types=1);

namespace Exqpay\\Tests\\Unit\\Http;

use Exqpay\\Http\\Request;
use Exqpay\\Http\\Response;
use Exqpay\\Http\\Router;
use PHPUnit\\Framework\\TestCase;

final class RouterTest extends TestCase
{
    public function testDispatchesExactMethodAndPath(): void
    {
        $router = new Router();
        $router->get('/api/v1/health', static fn (Request $request): Response =>
            Response::success(['status' => 'ok'], 200, $request->requestId)
        );

        $response = $router->dispatch(Request::fromValues('GET', '/api/v1/health', [], '', 'req-test'));

        self::assertSame(200, $response->status());
        self::assertStringContainsString('"status":"ok"', $response->body());
    }

    public function testUnknownRouteReturnsStandard404(): void
    {
        $router = new Router();
        $response = $router->dispatch(Request::fromValues('GET', '/missing'));

        self::assertSame(404, $response->status());
        self::assertStringContainsString('NOT_FOUND', $response->body());
    }
}
