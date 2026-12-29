<?php

declare(strict_types=1);

namespace Exqpay\\Http;

final class Request
{
    /** @param array<string, string> $headers */
    private function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $headers,
        public readonly string $rawBody,
        public readonly string $requestId
    ) {
    }

    /** @param array<string, string> $headers */
    public static function fromValues(
        string $method,
        string $path,
        array $headers = [],
        string $rawBody = '',
        ?string $requestId = null
    ): self {
        return new self(strtoupper($method), $path, $headers, $rawBody, $requestId ?? bin2hex(random_bytes(16)));
    }

    public static function fromGlobals(): self
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_') && is_string($value)) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = $value;
            }
        }

        if (isset($_SERVER['CONTENT_TYPE']) && is_string($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = $_SERVER['CONTENT_TYPE'];
        }

        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? $path : '/';

        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            $path,
            $headers,
            (string) file_get_contents('php://input'),
            bin2hex(random_bytes(16))
        );
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /** @return array<string, mixed>|null */
    public function json(): ?array
    {
        if ($this->rawBody === '') {
            return [];
        }

        try {
            $decoded = json_decode($this->rawBody, true, 64, JSON_THROW_ON_ERROR);
        } catch (\\JsonException) {
            return null;
        }

        return is_array($decoded) ? $decoded : null;
    }
}
