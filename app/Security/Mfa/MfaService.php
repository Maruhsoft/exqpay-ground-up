<?php
declare(strict_types=1);
namespace Exqpay\Security\Mfa;

use Exqpay\Security\Principal;
use PDO;
use RuntimeException;

final class MfaService
{
    public function __construct(private PDO $db, private SecretCipher $cipher, private string $issuer = 'Exqpay') {}

    /** @return array{secret:string,provisioning_uri:string} Display once; do not log or persist plaintext. */
    public function beginEnrollment(Principal $principal, string $accountLabel): array
    {
        $secret = Totp::generateSecret();
        $ciphertext = $this->cipher->encrypt($secret);
        $this->db->beginTransaction();
        try {
            $identityTable = $principal->type === 'customer' ? 'customers' : 'admins';
            $identity = $this->db->prepare("SELECT id FROM {$identityTable} WHERE id=:id AND status='active' LIMIT 1 FOR UPDATE");
            $identity->execute(['id' => $principal->id]);
            if ($identity->fetchColumn() === false) throw new RuntimeException('Active account is required for MFA enrollment.');

            $active = $this->db->prepare(
                "SELECT id FROM mfa_methods WHERE principal_type=:type AND principal_id=:id AND state='active' LIMIT 1 FOR UPDATE"
            );
            $active->execute(['type' => $principal->type, 'id' => $principal->id]);
            if ($active->fetchColumn() !== false) {
                throw new RuntimeException('MFA is already enabled. Verify the existing factor before replacing it.');
            }
            $revoke = $this->db->prepare(
                "UPDATE mfa_methods SET state='revoked' WHERE principal_type=:type AND principal_id=:id AND state='pending'"
            );
            $revoke->execute(['type' => $principal->type, 'id' => $principal->id]);
            $insert = $this->db->prepare(
                "INSERT INTO mfa_methods (principal_type,principal_id,method_type,secret_ciphertext,key_version,state,created_at)
                 VALUES (:type,:id,'totp',:secret,1,'pending',UTC_TIMESTAMP(6))"
            );
            $insert->bindValue(':type', $principal->type);
            $insert->bindValue(':id', $principal->id, PDO::PARAM_INT);
            $insert->bindValue(':secret', $ciphertext, PDO::PARAM_LOB);
            $insert->execute();
            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }

        return [
            'secret' => $secret,
            'provisioning_uri' => Totp::provisioningUri($secret, $accountLabel, $this->issuer),
        ];
    }

    /** @return list<string> Plaintext recovery codes are returned once only. */
    public function confirmEnrollment(Principal $principal, string $code): array
    {
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare(
                "SELECT id,secret_ciphertext,failed_attempts,locked_at FROM mfa_methods
                 WHERE principal_type=:type AND principal_id=:id AND state='pending'
                 ORDER BY id DESC LIMIT 1 FOR UPDATE"
            );
            $query->execute(['type' => $principal->type, 'id' => $principal->id]);
            $method = $query->fetch(PDO::FETCH_ASSOC);
            if (!$method || $method['locked_at'] !== null || (int) $method['failed_attempts'] >= 5) throw new RuntimeException('No usable pending MFA enrollment exists.');

            $secret = $this->cipher->decrypt($method['secret_ciphertext']);
            $step = Totp::verify($secret, trim($code));
            if ($step === null) {
                $attempts = min(255, (int) $method['failed_attempts'] + 1);
                $lockClause = $attempts >= 5 ? ',locked_at=UTC_TIMESTAMP(6)' : '';
                $failed = $this->db->prepare("UPDATE mfa_methods SET failed_attempts=:attempts{$lockClause} WHERE id=:id AND state='pending'");
                $failed->execute(['attempts' => $attempts, 'id' => $method['id']]);
                $this->db->commit();
                throw new RuntimeException('The authenticator code is invalid or expired.');
            }

            $activate = $this->db->prepare(
                "UPDATE mfa_methods SET state='active',confirmed_at=UTC_TIMESTAMP(6),last_used_step=:step,failed_attempts=0 WHERE id=:id AND state='pending'"
            );
            $activate->execute(['step' => $step, 'id' => $method['id']]);
            if ($activate->rowCount() !== 1) throw new RuntimeException('MFA enrollment could not be confirmed.');

            $codes = RecoveryCodes::generate();
            $insert = $this->db->prepare(
                'INSERT INTO mfa_recovery_codes (mfa_method_id,code_hash,created_at) VALUES (:method,:hash,UTC_TIMESTAMP(6))'
            );
            foreach ($codes as $recoveryCode) {
                $insert->execute(['method' => $method['id'], 'hash' => RecoveryCodes::hash($recoveryCode)]);
            }
            $this->db->commit();
            return $codes;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    /** Verify a fresh TOTP code and advance the MFA replay counter for a sensitive action. */
    public function verifyStepUp(Principal $principal, string $code): void
    {
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare(
                "SELECT id,secret_ciphertext,last_used_step FROM mfa_methods
                 WHERE principal_type=:type AND principal_id=:id AND state='active'
                 ORDER BY id DESC LIMIT 1 FOR UPDATE"
            );
            $query->execute(['type'=>$principal->type,'id'=>$principal->id]);
            $method = $query->fetch(PDO::FETCH_ASSOC);
            if (!$method) throw new RuntimeException('MFA is not enabled.');
            $secret = $this->cipher->decrypt($method['secret_ciphertext']);
            $step = Totp::verify($secret, trim($code), null, 1, $method['last_used_step'] === null ? null : (int)$method['last_used_step']);
            if ($step === null) throw new RuntimeException('A fresh authenticator code is required.');
            $update = $this->db->prepare('UPDATE mfa_methods SET last_used_step=:step WHERE id=:id AND (last_used_step IS NULL OR last_used_step<:compare)');
            $update->execute(['step'=>$step,'compare'=>$step,'id'=>$method['id']]);
            if ($update->rowCount() !== 1) throw new RuntimeException('Authenticator code has already been used.');
            $this->db->commit();
        } catch (\\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    /** Rotate administrator recovery codes after proving possession of the current TOTP factor. */
    public function rotateAdminRecoveryCodes(Principal $principal, string $code): array
    {
        if ($principal->type !== 'admin') throw new RuntimeException('This recovery operation is restricted to administrators.');
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare("SELECT id,secret_ciphertext,last_used_step FROM mfa_methods WHERE principal_type='admin' AND principal_id=:id AND state='active' ORDER BY id DESC LIMIT 1 FOR UPDATE");
            $query->execute(['id' => $principal->id]);
            $method = $query->fetch(PDO::FETCH_ASSOC);
            if (!$method) throw new RuntimeException('Administrator MFA is not configured.');
            $secret = $this->cipher->decrypt($method['secret_ciphertext']);
            $step = Totp::verify($secret, trim($code), null, 1, $method['last_used_step'] === null ? null : (int) $method['last_used_step']);
            if ($step === null) throw new RuntimeException('Current authenticator proof is invalid.');
            $mark = $this->db->prepare('UPDATE mfa_methods SET last_used_step=:step WHERE id=:id AND (last_used_step IS NULL OR last_used_step<:step_compare)');
            $mark->execute(['step' => $step, 'step_compare' => $step, 'id' => $method['id']]);
            if ($mark->rowCount() !== 1) throw new RuntimeException('Authenticator proof has already been used.');
            $revoke = $this->db->prepare('UPDATE mfa_recovery_codes SET used_at=COALESCE(used_at,UTC_TIMESTAMP(6)) WHERE mfa_method_id=:id');
            $revoke->execute(['id' => $method['id']]);
            $codes = RecoveryCodes::generate();
            $insert = $this->db->prepare('INSERT INTO mfa_recovery_codes (mfa_method_id,code_hash,created_at) VALUES (:method,:hash,UTC_TIMESTAMP(6))');
            foreach ($codes as $recoveryCode) $insert->execute(['method' => $method['id'], 'hash' => RecoveryCodes::hash($recoveryCode)]);
            $event = $this->db->prepare("INSERT INTO security_events (principal_type,principal_id,event_code,metadata,created_at) VALUES ('admin',:id,'admin.mfa.recovery_codes_rotated','{\"source\":\"authenticated_portal\",\"proof\":\"totp\"}',UTC_TIMESTAMP(6))");
            $event->execute(['id' => $principal->id]);
            $this->db->commit();
            return $codes;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }
    /** Customer MFA can be disabled after TOTP proof; administrator MFA is mandatory. */
    public function disable(Principal $principal, string $code): void
    {
        if ($principal->type === 'admin') {
            throw new RuntimeException('Administrator MFA cannot be disabled.');
        }
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare(
                "SELECT id,secret_ciphertext,last_used_step FROM mfa_methods
                 WHERE principal_type='customer' AND principal_id=:id AND state='active'
                 ORDER BY id DESC LIMIT 1 FOR UPDATE"
            );
            $query->execute(['id' => $principal->id]);
            $method = $query->fetch(PDO::FETCH_ASSOC);
            if (!$method) throw new RuntimeException('MFA is not enabled.');
            $secret = $this->cipher->decrypt($method['secret_ciphertext']);
            $step = Totp::verify($secret, trim($code), null, 1, $method['last_used_step'] === null ? null : (int) $method['last_used_step']);
            if ($step === null) throw new RuntimeException('The authenticator code is invalid or expired.');

            $update = $this->db->prepare("UPDATE mfa_methods SET state='revoked',last_used_step=:step WHERE id=:id");
            $update->execute(['step' => $step, 'id' => $method['id']]);
            $codes = $this->db->prepare('UPDATE mfa_recovery_codes SET used_at=COALESCE(used_at,UTC_TIMESTAMP(6)) WHERE mfa_method_id=:id');
            $codes->execute(['id' => $method['id']]);
            $revokeSessions = $this->db->prepare('UPDATE customer_sessions SET revoked_at=UTC_TIMESTAMP(6) WHERE customer_id=:id AND revoked_at IS NULL');
            $revokeSessions->execute(['id' => $principal->id]);
            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }
}
