<?php
declare(strict_types=1);

namespace Exqpay\Auth\Customer\OAuth;

interface OAuthStateStore
{
    public function create(string $provider, string $state, string $nonce, string $codeVerifier, string $redirectUri, int $ttlSeconds = 600, string $purpose = 'login', ?int $customerId = null): void;

    /** Atomically consumes a matching, unexpired state and returns its PKCE context once. */
    public function consume(string $provider, string $state): ?array;
}
