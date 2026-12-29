<?php

declare(strict_types=1);

namespace Exqpay\\Http;

final class Response
{
    /** @param array<string, mixed> $headers */
    public function __construct(
        private readonly int $status = 200,
        private readonly array $headers = [],
        private readonly string $body = ''
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function success(array $data = [], int $status = 200, ?string $requestId = null): self
    {
        return self::json([
            'success' => true,
            'data' => $data,
            'meta' => ['request_id' => $requestId ?? bin2hex(random_bytes(16))],
        ], $status);
    }

    /** @param array<string, mixed> $fields */
    public static function failure(
        string $code,
        string $message,
        int $status,
        array $fields = [],
        ?string $requestId = null
    ): self {
        $error = ['code' => $code, 'message' => $message];
        if ($fields !== []) {
            $error['fields'] = $fields;
        }

        return self::json([
            'success' => false,
            'error' => $error,
            'meta' => ['request_id' => $requestId ?? bin2hex(random_bytes(16))],
        ], $status);
    }

    /** @param array<string, mixed> $payload */
    public static function json(array $payload, int $status = 200, array $headers = []): self
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return new self(
            $status,
            ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store'] + $headers,
            $body
        );
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        echo $this->body;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }
}
