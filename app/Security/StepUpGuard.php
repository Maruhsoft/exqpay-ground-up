<?php
declare(strict_types=1);
namespace Exqpay\Security;

use PDO;
use RuntimeException;

final class StepUpGuard
{
    public function __construct(private PDO $db, private int $maxAgeSeconds = 300)
    {
        if ($maxAgeSeconds < 30 || $maxAgeSeconds > 3600) {
            throw new \InvalidArgumentException('Invalid step-up authentication window.');
        }
    }

    public function hasRecentMfa(string $type, string $sessionToken): bool
    {
        [$table] = match ($type) {
            'customer' => ['customer_sessions'],
            'admin' => ['admin_sessions'],
            default => throw new \InvalidArgumentException('Unknown principal type.'),
        };
        $statement = $this->db->prepare(
            "SELECT mfa_verified_at FROM {$table}
             WHERE token_hash=:hash AND revoked_at IS NULL
               AND expires_at>UTC_TIMESTAMP(6)
               AND last_seen_at>=DATE_SUB(UTC_TIMESTAMP(6), INTERVAL {$this->maxAgeSeconds} SECOND)
             LIMIT 1"
        );
        $statement->bindValue(':hash', SessionToken::hash($sessionToken), PDO::PARAM_LOB);
        $statement->execute();
        $verifiedAt = $statement->fetchColumn();
        if (!is_string($verifiedAt) || $verifiedAt === '') {
            return false;
        }
        return strtotime($verifiedAt . ' UTC') >= time() - $this->maxAgeSeconds;
    }

    public function requireRecentMfa(string $type, string $sessionToken): void
    {
        if (!$this->hasRecentMfa($type, $sessionToken)) {
            throw new RuntimeException('Recent MFA verification is required for this action.');
        }
    }
}
