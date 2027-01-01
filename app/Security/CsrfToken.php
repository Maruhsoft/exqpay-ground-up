<?php
declare(strict_types=1);
namespace Exqpay\Security;

final class CsrfToken
{
    public static function issue(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function matches(?string $sessionToken, ?string $requestToken): bool
    {
        if ($sessionToken === null || $requestToken === null || $sessionToken === '' || $requestToken === '') {
            return false;
        }
        return hash_equals($sessionToken, $requestToken);
    }
}
