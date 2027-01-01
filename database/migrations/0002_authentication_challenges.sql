-- Short-lived, single-use second-factor challenges. Apply only to the new Exqpay v2 database.
CREATE TABLE auth_challenges (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 principal_type ENUM('customer','admin') NOT NULL,
 principal_id BIGINT UNSIGNED NOT NULL,
 challenge_hash BINARY(32) NOT NULL UNIQUE,
 attempt_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
 expires_at DATETIME(6) NOT NULL,
 consumed_at DATETIME(6) NULL,
 created_at DATETIME(6) NOT NULL,
 KEY ix_auth_challenge_expiry(expires_at),
 KEY ix_auth_challenge_principal(principal_type,principal_id,consumed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
