<?php

declare(strict_types=1);

namespace Exqpay\Tests\Unit;

use Exqpay\Http\Request;
use Exqpay\Http\Response;
use Exqpay\Http\Router;
use PHPUnit\Framework\TestCase;

final class HttpFoundationTest extends TestCase
{
    public function testRequestNormalizesMethodHeadersAndPath(): void
    {
        $request = Request::fromValues(
            'get',
            '/api//v1/health/',
            ['Content-Type' => 'application/json'],
            '{"ping":true}',
            'request-test'
        );

        self::assertSame('GET', $request->method);
        self::assertSame('/api/v1/health', $request->path);
        self::assertSame('application/json', $request->header('content-type'));
        self::assertSame(['ping' => true], $request->json());
        self::assertSame('request-test', $request->requestId);
    }

    public function testInvalidJsonReturnsNull(): void
    {
        $request = Request::fromValues('POST', '/api/v1/test', [], '{invalid');

        self::assertNull($request->json());
    }

    public function testResponseIncludesSecurityHeadersAndRequestId(): void
    {
        $response = Response::success(['status' => 'ok'], 200, 'trace-123');
        $payload = json_decode($response->body(), true, 32, JSON_THROW_ON_ERROR);

        self::assertSame('trace-123', $payload['meta']['request_id']);
        self::assertSame('nosniff', $response->headers()['X-Content-Type-Options']);
        self::assertSame('DENY', $response->headers()['X-Frame-Options']);
        self::assertSame('no-store', $response->headers()['Cache-Control']);
    }

    public function testRouterReturns405AndAllowHeaderForKnownPath(): void
    {
        $router = new Router();
        $router->get('/api/v1/health', static fn (Request $request): Response => Response::success());

        $response = $router->dispatch(Request::fromValues('POST', '/api/v1/health'));

        self::assertSame(405, $response->status());
        self::assertSame('GET, OPTIONS', $response->headers()['Allow']);
    }

    public function testRouterReturns404ForUnknownPath(): void
    {
        $router = new Router();
        $response = $router->dispatch(Request::fromValues('GET', '/missing'));

        self::assertSame(404, $response->status());
    }

    public function testDuplicateRouteRegistrationIsRejected(): void
    {
        $router = new Router();
        $handler = static fn (Request $request): Response => Response::success();
        $router->get('/api/v1/health', $handler);

        $this->expectException(\LogicException::class);
        $router->get('/api/v1/health/', $handler);
    }
}
