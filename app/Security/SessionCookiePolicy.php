<?php
declare(strict_types=1);

namespace Exqpay\Security;

final class SessionCookiePolicy
{
    public static function customer(bool $secure = true): array
    {
        return [
            'name' => $secure ? '__Host-exqpay_customer' : 'exqpay_customer',
            'path' => '/',
            'domain' => null,
            'secure' => $secure,
            'httponly' => true,
            'samesite' => self::sameSite((string) (getenv('SESSION_SAME_SITE') ?: 'Lax'), 'Lax'),
        ];
    }

    public static function admin(bool $secure = true): array
    {
        return [
            'name' => $secure ? '__Host-exqpay_admin' : 'exqpay_admin',
            'path' => '/',
            'domain' => null,
            'secure' => $secure,
            'httponly' => true,
            'samesite' => self::sameSite((string) (getenv('SESSION_ADMIN_SAME_SITE') ?: 'Strict'), 'Strict'),
        ];
    }

    private static function sameSite(string $value, string $fallback): string
    {
        foreach (['Lax', 'Strict', 'None'] as $allowed) {
            if (strcasecmp($value, $allowed) === 0) {
                return $allowed;
            }
        }
        return $fallback;
    }
}
