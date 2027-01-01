-- Verified customer-owned bank beneficiaries and explicit whitelist state.
CREATE TABLE customer_bank_accounts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    public_id CHAR(26) NOT NULL UNIQUE,
    country_code CHAR(2) NOT NULL,
    currency_code CHAR(3) NOT NULL,
    bank_code VARCHAR(40) NOT NULL,
    bank_name VARCHAR(160) NOT NULL,
    account_number_ciphertext VARBINARY(1024) NOT NULL,
    account_number_fingerprint BINARY(32) NOT NULL,
    account_number_last4 CHAR(4) NOT NULL,
    account_name VARCHAR(160) NOT NULL,
    ownership_status ENUM('pending','verified','failed','expired') NOT NULL DEFAULT 'pending',
    whitelist_status ENUM('pending','whitelisted','blocked','revoked') NOT NULL DEFAULT 'pending',
    verification_method ENUM('provider_lookup','micro_deposit','manual_review') NOT NULL,
    verification_reference VARCHAR(160) NULL,
    verified_at DATETIME(6) NULL,
    whitelisted_at DATETIME(6) NULL,
    whitelisted_by BIGINT UNSIGNED NULL,
    blocked_reason VARCHAR(1000) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME(6) NOT NULL,
    updated_at DATETIME(6) NOT NULL,
    UNIQUE KEY uq_bank_customer_fingerprint(customer_id,account_number_fingerprint,currency_code),
    KEY ix_bank_customer_eligibility(customer_id,is_active,ownership_status,whitelist_status),
    KEY ix_bank_whitelist_queue(whitelist_status,created_at),
    CONSTRAINT fk_bank_customer FOREIGN KEY(customer_id) REFERENCES customers(id),
    CONSTRAINT fk_bank_whitelisted_by FOREIGN KEY(whitelisted_by) REFERENCES admins(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE customer_bank_account_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bank_account_id BIGINT UNSIGNED NOT NULL,
    actor_type ENUM('customer','admin','system') NOT NULL,
    actor_id BIGINT UNSIGNED NULL,
    event_type ENUM('created','ownership_verified','ownership_failed','whitelisted','blocked','revoked','reactivated','details_changed') NOT NULL,
    reason VARCHAR(1000) NULL,
    metadata JSON NULL,
    created_at DATETIME(6) NOT NULL,
    KEY ix_bank_account_event(bank_account_id,created_at),
    KEY ix_bank_event_actor(actor_type,actor_id,created_at),
    CONSTRAINT fk_bank_event_account FOREIGN KEY(bank_account_id) REFERENCES customer_bank_accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Every withdrawal references a beneficiary row, never arbitrary account details.
CREATE TABLE customer_withdrawal_destinations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    bank_account_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME(6) NOT NULL,
    UNIQUE KEY uq_withdrawal_destination_customer_bank(customer_id,bank_account_id),
    CONSTRAINT fk_withdrawal_destination_customer FOREIGN KEY(customer_id) REFERENCES customers(id),
    CONSTRAINT fk_withdrawal_destination_bank FOREIGN KEY(bank_account_id) REFERENCES customer_bank_accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
