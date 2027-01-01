<?php
declare(strict_types=1);

namespace Exqpay\Auth\Customer\OAuth;

use InvalidArgumentException;

final class OAuthProviderRegistry
{
    /** @param iterable<OAuthProvider> $providers */
    public function __construct(iterable $providers)
    {
        foreach ($providers as $provider) {
            if (isset($this->providers[$provider->key()])) {
                throw new InvalidArgumentException('Duplicate customer OAuth provider.');
            }
            $this->providers[$provider->key()] = $provider;
        }
    }

    /** @var array<string, OAuthProvider> */
    private array $providers = [];

    public function get(string $key): OAuthProvider
    {
        $provider = $this->providers[$key] ?? null;
        if (!$provider instanceof OAuthProvider) {
            throw new InvalidArgumentException('Customer OAuth provider is not enabled.');
        }
        return $provider;
    }

    /** @return list<string> */
    public function enabledProviders(): array
    {
        return array_keys($this->providers);
    }
}
