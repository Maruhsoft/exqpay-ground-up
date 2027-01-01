<?php
declare(strict_types=1);
namespace Exqpay\Security;

use PDO;

final class SessionStore
{
    public function __construct(private PDO $db, private int $idleTimeoutSeconds = 1800)
    {
        if ($idleTimeoutSeconds < 60) {
            throw new \InvalidArgumentException('Session idle timeout must be at least 60 seconds.');
        }
    }

    public function create(
        Principal $principal,
        string $token,
        \DateTimeImmutable $expiresAt,
        ?string $ip = null,
        ?string $userAgent = null,
        ?\DateTimeImmutable $mfaVerifiedAt = null
    ): void {
        [$table, $owner] = $this->scope($principal->type);
        $statement = $this->db->prepare(
            "INSERT INTO {$table} ({$owner},token_hash,ip_address,user_agent_hash,mfa_verified_at,last_seen_at,expires_at,created_at)
             VALUES (:owner,:hash,:ip,:ua,:mfa,UTC_TIMESTAMP(6),:expires,UTC_TIMESTAMP(6))"
        );
        $statement->bindValue(':owner', $principal->id, PDO::PARAM_INT);
        $statement->bindValue(':hash', SessionToken::hash($token), PDO::PARAM_LOB);
        $packedIp = $ip !== null ? @inet_pton($ip) : false;
        $statement->bindValue(':ip', $packedIp === false ? null : $packedIp, $packedIp === false ? PDO::PARAM_NULL : PDO::PARAM_LOB);
        $uaHash = $userAgent !== null ? hash('sha256', $userAgent, true) : null;
        $statement->bindValue(':ua', $uaHash, $uaHash === null ? PDO::PARAM_NULL : PDO::PARAM_LOB);
        $mfa = $mfaVerifiedAt?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
        $statement->bindValue(':mfa', $mfa, $mfa === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $statement->bindValue(':expires', $expiresAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u'));
        $statement->execute();
    }

    public function resolve(string $type, string $token): ?Principal
    {
        [$table, $owner, $identityTable] = $this->scope($type);
        $hash = SessionToken::hash($token);
        $sql = "SELECT s.{$owner} FROM {$table} s
                INNER JOIN {$identityTable} p ON p.id=s.{$owner}
                WHERE s.token_hash=:hash AND s.revoked_at IS NULL
                  AND s.expires_at>UTC_TIMESTAMP(6) AND p.status='active'
                  AND s.last_seen_at>=DATE_SUB(UTC_TIMESTAMP(6), INTERVAL {$this->idleTimeoutSeconds} SECOND)
                LIMIT 1";
        $statement = $this->db->prepare($sql);
        $statement->bindValue(':hash', $hash, PDO::PARAM_LOB);
        $statement->execute();
        $id = $statement->fetchColumn();
        if ($id === false) {
            return null;
        }

        $touch = $this->db->prepare(
            "UPDATE {$table} SET last_seen_at=UTC_TIMESTAMP(6) WHERE token_hash=:hash AND revoked_at IS NULL"
        );
        $touch->bindValue(':hash', $hash, PDO::PARAM_LOB);
        $touch->execute();

        return new Principal($type, (int) $id);
    }

    public function markMfaVerified(string $type, string $token, \\DateTimeImmutable $verifiedAt): bool
    {
        [$table] = $this->scope($type);
        $statement = $this->db->prepare(
            "UPDATE {$table} SET mfa_verified_at=:verified,last_seen_at=UTC_TIMESTAMP(6)
             WHERE token_hash=:hash AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP(6)"
        );
        $statement->bindValue(':verified', $verifiedAt->setTimezone(new \\DateTimeZone('UTC'))->format('Y-m-d H:i:s.u'));
        $statement->bindValue(':hash', SessionToken::hash($token), PDO::PARAM_LOB);
        $statement->execute();
        return $statement->rowCount() === 1;
    }

    public function revoke(string $type, string $token): void
    {
        [$table] = $this->scope($type);
        $statement = $this->db->prepare(
            "UPDATE {$table} SET revoked_at=UTC_TIMESTAMP(6) WHERE token_hash=:hash AND revoked_at IS NULL"
        );
        $statement->bindValue(':hash', SessionToken::hash($token), PDO::PARAM_LOB);
        $statement->execute();
    }

    public function revokeAll(Principal $principal): void
    {
        [$table, $owner] = $this->scope($principal->type);
        $statement = $this->db->prepare(
            "UPDATE {$table} SET revoked_at=UTC_TIMESTAMP(6) WHERE {$owner}=:id AND revoked_at IS NULL"
        );
        $statement->execute(['id' => $principal->id]);
    }

    /** @return array{string,string,string} */
    private function scope(string $type): array
    {
        return match ($type) {
            'customer' => ['customer_sessions', 'customer_id', 'customers'],
            'admin' => ['admin_sessions', 'admin_id', 'admins'],
            default => throw new \InvalidArgumentException('Unknown principal type.'),
        };
    }
}
