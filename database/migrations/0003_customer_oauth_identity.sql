-- Customer OAuth identities only. No administrator OAuth identity path is created.
CREATE TABLE customer_oauth_identities (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 customer_id BIGINT UNSIGNED NOT NULL,
 provider VARCHAR(40) NOT NULL,
 provider_subject VARCHAR(255) NOT NULL,
 provider_email VARCHAR(254) NULL,
 email_verified TINYINT(1) NOT NULL DEFAULT 0,
 created_at DATETIME(6) NOT NULL,
 last_login_at DATETIME(6) NULL,
 UNIQUE KEY uq_customer_oauth_subject(provider, provider_subject),
 UNIQUE KEY uq_customer_oauth_customer_provider(customer_id, provider),
 KEY ix_customer_oauth_customer(customer_id),
 CONSTRAINT fk_customer_oauth_customer FOREIGN KEY(customer_id) REFERENCES customers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE customer_oauth_states (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 provider VARCHAR(40) NOT NULL,
 state_hash BINARY(32) NOT NULL,
 nonce_hash BINARY(32) NOT NULL,
 code_verifier_ciphertext VARBINARY(256) NOT NULL,
 redirect_uri VARCHAR(2048) NOT NULL,
 expires_at DATETIME(6) NOT NULL,
 consumed_at DATETIME(6) NULL,
 created_at DATETIME(6) NOT NULL,
 UNIQUE KEY uq_customer_oauth_state(state_hash),
 KEY ix_customer_oauth_state_expiry(expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
