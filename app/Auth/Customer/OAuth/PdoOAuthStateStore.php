<?php
declare(strict_types=1);

namespace Exqpay\Auth\Customer\OAuth;

use Exqpay\Security\Mfa\SecretCipher;
use PDO;
use RuntimeException;

final class PdoOAuthStateStore implements OAuthStateStore
{
    public function __construct(private PDO $db, private SecretCipher $cipher) {}

    public function create(string $provider, string $state, string $nonce, string $codeVerifier, string $redirectUri, int $ttlSeconds = 600): void
    {
        if ($ttlSeconds < 60 || $ttlSeconds > 900 || strlen($codeVerifier) < 43 || strlen($codeVerifier) > 128) {
            throw new RuntimeException('Invalid OAuth state lifetime or PKCE verifier.');
        }
        $query = $this->db->prepare(
            'INSERT INTO customer_oauth_states (provider, state_hash, nonce_hash, code_verifier_ciphertext, redirect_uri, expires_at, created_at)
             VALUES (:provider, :state, :nonce, :verifier, :redirect, DATE_ADD(UTC_TIMESTAMP(6), INTERVAL :ttl SECOND), UTC_TIMESTAMP(6))'
        );
        $query->bindValue(':provider', $provider);
        $query->bindValue(':state', hash('sha256', $state, true), PDO::PARAM_LOB);
        $query->bindValue(':nonce', hash('sha256', $nonce, true), PDO::PARAM_LOB);
        $query->bindValue(':verifier', $this->cipher->encrypt($codeVerifier), PDO::PARAM_LOB);
        $query->bindValue(':redirect', $redirectUri);
        $query->bindValue(':ttl', $ttlSeconds, PDO::PARAM_INT);
        $query->execute();
    }

    public function consume(string $provider, string $state): ?array
    {
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare(
                'SELECT id, nonce_hash, code_verifier_ciphertext, redirect_uri FROM customer_oauth_states
                 WHERE provider=:provider AND state_hash=:state AND consumed_at IS NULL AND expires_at>UTC_TIMESTAMP(6)
                 LIMIT 1 FOR UPDATE'
            );
            $query->bindValue(':provider', $provider);
            $query->bindValue(':state', hash('sha256', $state, true), PDO::PARAM_LOB);
            $query->execute();
            $row = $query->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                $this->db->commit();
                return null;
            }
            $consume = $this->db->prepare('UPDATE customer_oauth_states SET consumed_at=UTC_TIMESTAMP(6) WHERE id=:id AND consumed_at IS NULL');
            $consume->execute(['id' => $row['id']]);
            if ($consume->rowCount() !== 1) {
                throw new RuntimeException('OAuth state was already consumed.');
            }
            $this->db->commit();
            return [
                'nonce_hash' => $row['nonce_hash'],
                'code_verifier' => $this->cipher->decrypt((string) $row['code_verifier_ciphertext']),
                'redirect_uri' => $row['redirect_uri'],
            ];
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }
}
