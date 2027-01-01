<?php
declare(strict_types=1);

use Exqpay\Config\Environment;
use Exqpay\Database\Connection;
use Exqpay\Security\Mfa\MfaCipherFactory;
use Exqpay\Security\Mfa\RecoveryCodes;
use Exqpay\Security\Mfa\Totp;

require dirname(__DIR__) . '/vendor/autoload.php';\nEnvironment::load(dirname(__DIR__) . '/.env');

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This command can only run from the CLI.\n");
    exit(1);
}
if ($argc !== 3) {
    fwrite(STDERR, "Usage: php bin/provision-admin.php <username> <email>\n");
    exit(1);
}

$username = strtolower(trim($argv[1]));
$email = strtolower(trim($argv[2]));
if (!preg_match('/^[a-z0-9._-]{3,80}$/D', $username) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Provide a valid username and email address.\n");
    exit(1);
}

fwrite(STDOUT, "Administrator password (minimum 14 characters): ");
$canHide = function_exists('shell_exec') && DIRECTORY_SEPARATOR === '/';
if ($canHide) @shell_exec('stty -echo');
$password = trim((string) fgets(STDIN));
if ($canHide) {
    @shell_exec('stty echo');
    fwrite(STDOUT, PHP_EOL);
}
if (strlen($password) < 14 || hash_equals(strtolower($password), $username)) {
    fwrite(STDERR, "Password does not meet the minimum policy.\n");
    exit(1);
}

try {
    $db = Connection::fromEnvironment();
    $cipher = MfaCipherFactory::fromEnvironment();
    $secret = Totp::generateSecret();
    $ciphertext = $cipher->encrypt($secret);
    $recoveryCodes = RecoveryCodes::generate();
    $db->beginTransaction();

    $roleQuery = $db->prepare("SELECT id FROM roles WHERE code='owner' LIMIT 1");
    $roleQuery->execute();
    $ownerRoleId = $roleQuery->fetchColumn();
    if ($ownerRoleId === false) {
        throw new RuntimeException('Owner role is missing. Apply the v2 RBAC seed first.');
    }

    $insertAdmin = $db->prepare(
        "INSERT INTO admins (public_id,username,email,password_hash,status,mfa_required,created_at,updated_at)
         VALUES (:public_id,:username,:email,:password,'active',1,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))"
    );
    $insertAdmin->execute([
        'public_id' => strtoupper(substr(bin2hex(random_bytes(16)), 0, 26)),
        'username' => $username,
        'email' => $email,
        'password' => password_hash($password, PASSWORD_ARGON2ID),
    ]);
    $adminId = (int) $db->lastInsertId();

    $assign = $db->prepare(
        'INSERT INTO admin_role_assignments (admin_id,role_id,assigned_at) VALUES (:admin,:role,UTC_TIMESTAMP(6))'
    );
    $assign->execute(['admin' => $adminId, 'role' => $ownerRoleId]);

    $mfa = $db->prepare(
        "INSERT INTO mfa_methods (principal_type,principal_id,method_type,secret_ciphertext,key_version,state,confirmed_at,created_at)
         VALUES ('admin',:id,'totp',:secret,1,'active',UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))"
    );
    $mfa->bindValue(':id', $adminId, PDO::PARAM_INT);
    $mfa->bindValue(':secret', $ciphertext, PDO::PARAM_LOB);
    $mfa->execute();
    $methodId = (int) $db->lastInsertId();

    $insertCode = $db->prepare(
        'INSERT INTO mfa_recovery_codes (mfa_method_id,code_hash,created_at) VALUES (:method,:hash,UTC_TIMESTAMP(6))'
    );
    foreach ($recoveryCodes as $code) {
        $insertCode->execute(['method' => $methodId, 'hash' => RecoveryCodes::hash($code)]);
    }

    $event = $db->prepare(
        "INSERT INTO security_events (principal_type,principal_id,event_code,metadata,created_at)
         VALUES ('admin',:id,'admin.provisioned','{"source":"cli","mfa_enabled":true}',UTC_TIMESTAMP(6))"
    );
    $event->execute(['id' => $adminId]);
    $db->commit();

    $issuer = getenv('MFA_ISSUER') ?: 'Exqpay';
    fwrite(STDOUT, "\nAdministrator created and mandatory MFA enabled.\n");
    fwrite(STDOUT, "Username: {$username}\nEmail: {$email}\n");
    fwrite(STDOUT, "Authenticator secret (displayed once): {$secret}\n");
    fwrite(STDOUT, "Provisioning URI: " . Totp::provisioningUri($secret, $email, $issuer) . "\n");
    fwrite(STDOUT, "Recovery codes (store securely; each works once):\n");
    foreach ($recoveryCodes as $code) fwrite(STDOUT, "  {$code}\n");
    fwrite(STDOUT, "\nSign in at the administrator portal and use the authenticator code.\n");
} catch (Throwable $error) {
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) $db->rollBack();
    fwrite(STDERR, "Administrator provisioning failed: " . $error->getMessage() . "\n");
    exit(1);
}
