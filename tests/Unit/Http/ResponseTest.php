<?php

declare(strict_types=1);

namespace Exqpay\\Tests\\Unit\\Http;

use Exqpay\\Http\\Response;
use PHPUnit\\Framework\\TestCase;

final class ResponseTest extends TestCase
{
    public function testSuccessResponseUsesStandardEnvelope(): void
    {
        $response = Response::success(['status' => 'ok'], 200, 'request-123');
        $payload = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(200, $response->status());
        self::assertTrue($payload['success']);
        self::assertSame('ok', $payload['data']['status']);
        self::assertSame('request-123', $payload['meta']['request_id']);
    }

    public function testFailureResponseUsesStandardEnvelope(): void
    {
        $response = Response::failure('NOT_FOUND', 'Not found.', 404, [], 'request-456');
        $payload = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(404, $response->status());
        self::assertFalse($payload['success']);
        self::assertSame('NOT_FOUND', $payload['error']['code']);
        self::assertSame('request-456', $payload['meta']['request_id']);
    }
}
