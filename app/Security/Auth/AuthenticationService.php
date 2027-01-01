<?php
declare(strict_types=1);
namespace Exqpay\Security\Auth;

use Exqpay\Security\Mfa\SecretCipher;
use Exqpay\Security\Mfa\Totp;
use Exqpay\Security\Principal;
use Exqpay\Security\SessionStore;
use Exqpay\Security\SessionToken;
use PDO;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

final class AuthenticationService
{
    public function __construct(
        private PDO $db,
        private SessionStore $sessions,
        private SecretCipher $cipher,
        private int $sessionLifetimeSeconds = 43200,
        private int $maxAttempts = 8,
        private int $attemptWindowSeconds = 900
    ) {
        if ($sessionLifetimeSeconds < 300 || $maxAttempts < 1 || $attemptWindowSeconds < 60) {
            throw new \InvalidArgumentException('Invalid authentication policy.');
        }
    }

    public function login(
        string $type,
        string $identifier,
        string $password,
        ?string $ip = null,
        ?string $userAgent = null
    ): AuthResult {
        if (!in_array($type, ['customer', 'admin'], true)) {
            throw new \InvalidArgumentException('Invalid authentication boundary.');
        }
        $identifier = strtolower(trim($identifier));
        if ($identifier === '' || $password === '' || strlen($password) > 4096) {
            throw new RuntimeException('Invalid credentials.');
        }

        $identifierHash = hash('sha256', $type . "\0" . $identifier, true);
        $ipPacked = $ip !== null ? @inet_pton($ip) : false;
        $this->assertNotThrottled($type, $identifierHash, $ipPacked === false ? null : $ipPacked);

        $principal = $this->findPrincipal($type, $identifier);
        $valid = $principal !== null
            && $principal['status'] === 'active'
            && is_string($principal['password_hash'])
            && password_verify($password, $principal['password_hash']);

        $this->recordAttempt($type, $identifierHash, $ipPacked === false ? null : $ipPacked, $valid);
        if (!$valid) {
            throw new RuntimeException('Invalid credentials.');
        }

        if (password_needs_rehash($principal['password_hash'], PASSWORD_ARGON2ID)) {
            $rehash = password_hash($password, PASSWORD_ARGON2ID);
            $table = $type === 'admin' ? 'admins' : 'customers';
            $update = $this->db->prepare("UPDATE {$table} SET password_hash=:hash, updated_at=UTC_TIMESTAMP(6) WHERE id=:id");
            $update->execute(['hash' => $rehash, 'id' => $principal['id']]);
        }

        $identity = new Principal($type, (int) $principal['id']);
        $mfa = $this->activeMfaMethod($identity);
        if ($type === 'admin' && $mfa === null) {
            throw new RuntimeException('Administrator MFA enrollment is required before login.');
        }
        if ($mfa !== null) {
            return AuthResult::mfaRequired($this->createChallenge($identity));
        }

        return $this->issueSession($identity, $ip, $userAgent, null);
    }

    public function completeMfaLogin(
        string $type,
        string $challengeToken,
        string $code,
        ?string $ip = null,
        ?string $userAgent = null
    ): AuthResult {
        if (!in_array($type, ['customer', 'admin'], true) || strlen($challengeToken) < 40 || strlen($challengeToken) > 128) {
            throw new RuntimeException('Invalid or expired authentication challenge.');
        }
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare(
                'SELECT id, principal_id, attempt_count FROM auth_challenges
                 WHERE principal_type=:type AND challenge_hash=:hash
                   AND consumed_at IS NULL AND attempt_count<5 AND expires_at>UTC_TIMESTAMP(6)
                 LIMIT 1 FOR UPDATE'
            );
            $query->bindValue(':type', $type);
            $query->bindValue(':hash', hash('sha256', $challengeToken, true), PDO::PARAM_LOB);
            $query->execute();
            $challenge = $query->fetch(PDO::FETCH_ASSOC);
            if (!$challenge) {
                throw new RuntimeException('Invalid or expired authentication challenge.');
            }

            $principal = new Principal($type, (int) $challenge['principal_id']);
            $identityTable = $type === 'admin' ? 'admins' : 'customers';
            $statusQuery = $this->db->prepare("SELECT status FROM {$identityTable} WHERE id=:id LIMIT 1");
            $statusQuery->execute(['id' => $principal->id]);
            if ($statusQuery->fetchColumn() !== 'active') {
                throw new RuntimeException('Invalid or expired authentication challenge.');
            }
            $method = $this->activeMfaMethod($principal);
            if ($method === null) {
                throw new RuntimeException('MFA is not configured.');
            }
            $secret = $this->cipher->decrypt($method['secret_ciphertext']);
            $acceptedStep = Totp::verify($secret, trim($code), null, 1, $method['last_used_step'] === null ? null : (int) $method['last_used_step']);
            if ($acceptedStep !== null) {
                $mark = $this->db->prepare('UPDATE mfa_methods SET last_used_step=:step_update WHERE id=:id AND (last_used_step IS NULL OR last_used_step<:step_compare)');
                $mark->execute(['step_update' => $acceptedStep, 'step_compare' => $acceptedStep, 'id' => $method['id']]);
                if ($mark->rowCount() !== 1) {
                    $failed = $this->db->prepare('UPDATE auth_challenges SET attempt_count=attempt_count+1 WHERE id=:id AND consumed_at IS NULL');
                    $failed->execute(['id' => $challenge['id']]);
                    $this->db->commit();
                    throw new RuntimeException('Invalid or expired authentication challenge.');
                }
            } else {
                // A wrong authenticator code is counted below through the recovery-code path.
                $codes = $this->db->prepare('SELECT id,code_hash FROM mfa_recovery_codes WHERE mfa_method_id=:method AND used_at IS NULL FOR UPDATE');
                $codes->execute(['method' => $method['id']]);
                $matchedId = null;
                foreach ($codes->fetchAll(PDO::FETCH_ASSOC) as $recovery) {
                    if (password_verify(strtoupper(trim($code)), $recovery['code_hash'])) {
                        $matchedId = (int) $recovery['id'];
                        break;
                    }
                }
                if ($matchedId === null) {
                    $failed = $this->db->prepare('UPDATE auth_challenges SET attempt_count=attempt_count+1 WHERE id=:id AND consumed_at IS NULL');
                    $failed->execute(['id' => $challenge['id']]);
                    $this->db->commit();
                    throw new RuntimeException('Invalid or expired authentication challenge.');
                }
                $consumeCode = $this->db->prepare('UPDATE mfa_recovery_codes SET used_at=UTC_TIMESTAMP(6) WHERE id=:id AND used_at IS NULL');
                $consumeCode->execute(['id' => $matchedId]);
                if ($consumeCode->rowCount() !== 1) {
                    throw new RuntimeException('Invalid or expired authentication challenge.');
                }
            }
            $consume = $this->db->prepare('UPDATE auth_challenges SET consumed_at=UTC_TIMESTAMP(6) WHERE id=:id AND consumed_at IS NULL');
            $consume->execute(['id' => $challenge['id']]);
            if ($consume->rowCount() !== 1) {
                throw new RuntimeException('Invalid or expired authentication challenge.');
            }
            $this->db->commit();

            return $this->issueSession($principal, $ip, $userAgent, new DateTimeImmutable('now', new DateTimeZone('UTC')));
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    private function findPrincipal(string $type, string $identifier): ?array
    {
        if ($type === 'customer') {
            $statement = $this->db->prepare('SELECT id,password_hash,status,0 AS mfa_required FROM customers WHERE email_normalized=:identifier LIMIT 1');
        } else {
            $statement = $this->db->prepare('SELECT id,password_hash,status,mfa_required FROM admins WHERE username=:username OR LOWER(email)=:email LIMIT 1');
        }
        $statement->execute($type === 'admin' ? ['username' => $identifier, 'email' => $identifier] : ['identifier' => $identifier]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function activeMfaMethod(Principal $principal): ?array
    {
        $statement = $this->db->prepare(
            "SELECT id,secret_ciphertext,last_used_step FROM mfa_methods
             WHERE principal_type=:type AND principal_id=:id AND state='active'
             ORDER BY id DESC LIMIT 1"
        );
        $statement->execute(['type' => $principal->type, 'id' => $principal->id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function createChallenge(Principal $principal): string
    {
        $token = SessionToken::issue();
        $statement = $this->db->prepare(
            'INSERT INTO auth_challenges (principal_type,principal_id,challenge_hash,expires_at,created_at)
             VALUES (:type,:id,:hash,DATE_ADD(UTC_TIMESTAMP(6), INTERVAL 5 MINUTE),UTC_TIMESTAMP(6))'
        );
        $statement->bindValue(':type', $principal->type);
        $statement->bindValue(':id', $principal->id, PDO::PARAM_INT);
        $statement->bindValue(':hash', hash('sha256', $token, true), PDO::PARAM_LOB);
        $statement->execute();
        return $token;
    }

    private function issueSession(Principal $principal, ?string $ip, ?string $userAgent, ?DateTimeImmutable $mfaVerifiedAt): AuthResult
    {
        $token = SessionToken::issue();
        $expires = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('+' . $this->sessionLifetimeSeconds . ' seconds');
        $this->sessions->create($principal, $token, $expires, $ip, $userAgent, $mfaVerifiedAt);
        return AuthResult::authenticated($token, $expires);
    }

    private function assertNotThrottled(string $type, string $identifierHash, ?string $ip): void
    {
        $sql = 'SELECT COUNT(*) FROM login_attempts WHERE principal_type=:type AND succeeded=0
                AND attempted_at>=DATE_SUB(UTC_TIMESTAMP(6), INTERVAL ' . (int) $this->attemptWindowSeconds . ' SECOND)
                AND (identifier_hash=:identifier';
        if ($ip !== null) {
            $sql .= ' OR ip_address=:ip';
        }
        $sql .= ')';
        $statement = $this->db->prepare($sql);
        $statement->bindValue(':type', $type);
        $statement->bindValue(':identifier', $identifierHash, PDO::PARAM_LOB);
        if ($ip !== null) {
            $statement->bindValue(':ip', $ip, PDO::PARAM_LOB);
        }
        $statement->execute();
        if ((int) $statement->fetchColumn() >= $this->maxAttempts) {
            throw new RuntimeException('Too many login attempts. Try again later.');
        }
    }

    private function recordAttempt(string $type, string $identifierHash, ?string $ip, bool $succeeded): void
    {
        $statement = $this->db->prepare(
            'INSERT INTO login_attempts (principal_type,identifier_hash,ip_address,succeeded,attempted_at)
             VALUES (:type,:identifier,:ip,:succeeded,UTC_TIMESTAMP(6))'
        );
        $statement->bindValue(':type', $type);
        $statement->bindValue(':identifier', $identifierHash, PDO::PARAM_LOB);
        $statement->bindValue(':ip', $ip, $ip === null ? PDO::PARAM_NULL : PDO::PARAM_LOB);
        $statement->bindValue(':succeeded', $succeeded ? 1 : 0, PDO::PARAM_INT);
        $statement->execute();
    }
}
