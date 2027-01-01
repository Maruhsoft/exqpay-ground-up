<?php

declare(strict_types=1);

namespace Exqpay\Http;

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

    /** @param array<string, mixed> $fields
     *  @param array<string, string|list<string>> $headers
     */
    public static function failure(
        string $code,
        string $message,
        int $status,
        array $fields = [],
        ?string $requestId = null,
        array $headers = []
    ): self {
        $error = ['code' => $code, 'message' => $message];
        if ($fields !== []) {
            $error['fields'] = $fields;
        }

        return self::json([
            'success' => false,
            'error' => $error,
            'meta' => ['request_id' => $requestId ?? bin2hex(random_bytes(16))],
        ], $status, $headers);
    }

    /** @param array<string, mixed> $payload
     *  @param array<string, string> $headers
     */
    public static function json(array $payload, int $status = 200, array $headers = []): self
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        $securityHeaders = [
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'; base-uri 'none'",
        ];

        return new self($status, $headers + $securityHeaders, $body);
    }

    /** @param array<string, string|list<string>> $headers */
    public static function redirect(string $location, int $status = 303, array $headers = []): self
    {
        if (!in_array($status, [302, 303, 307, 308], true) || !str_starts_with($location, '/') || str_starts_with($location, '//') || preg_match('/[\\r\\n\\x00-\\x1F]/', $location)) {
            throw new \InvalidArgumentException('Invalid same-origin redirect.');
        }
        return new self($status, $headers + [
            'Location' => $location,
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'X-Frame-Options' => 'DENY',
        ], '');
    }

    public static function providerRedirect(string $location, array $headers = []): self
    {
        $parts = parse_url($location);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
            || strtolower((string) ($parts['host'] ?? '')) !== 'accounts.google.com'
            || ($parts['path'] ?? '') !== '/o/oauth2/v2/auth'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || preg_match('/[\\r\\n\\x00-\\x1F]/', $location)) {
            throw new \InvalidArgumentException('Invalid Google authorization redirect.');
        }
        return new self(302, $headers + [
            'Location' => $location,
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
        ], '');
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            foreach (is_array($value) ? $value : [$value] as $headerValue) {
                header($name . ': ' . $headerValue, $name !== 'Set-Cookie' || count(is_array($value) ? $value : [$value]) === 1);
            }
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

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }
}
