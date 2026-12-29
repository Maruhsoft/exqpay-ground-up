-- Exqpay v2 supplemental schema draft
-- Completes supporting tables omitted from physical-schema-draft.sql.
-- MySQL 8.0+, InnoDB, utf8mb4. Do not apply until reviewed with core draft.

CREATE TABLE mfa_methods (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  principal_type ENUM('customer','admin') NOT NULL,
  principal_id BIGINT UNSIGNED NOT NULL,
  method ENUM('totp','webauthn') NOT NULL,
  secret_ciphertext VARBINARY(1024) NULL,
  credential_id VARBINARY(1024) NULL,
  public_key VARBINARY(2048) NULL,
  enabled_at DATETIME(6) NULL,
  revoked_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL,
  KEY ix_mfa_principal (principal_type,principal_id,revoked_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE mfa_recovery_codes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  principal_type ENUM('customer','admin') NOT NULL,
  principal_id BIGINT UNSIGNED NOT NULL,
  code_hash BINARY(32) NOT NULL,
  used_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL,
  KEY ix_recovery_principal (principal_type,principal_id,used_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE login_attempts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  principal_type ENUM('customer','admin','unknown') NOT NULL,
  identifier_hash BINARY(32) NOT NULL,
  ip_address VARBINARY(16) NULL,
  outcome ENUM('success','failure','throttled','challenge') NOT NULL,
  created_at DATETIME(6) NOT NULL,
  KEY ix_login_identifier_time (identifier_hash,created_at),
  KEY ix_login_ip_time (ip_address,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE customer_security_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id BIGINT UNSIGNED NOT NULL,
  event_code VARCHAR(100) NOT NULL,
  ip_address VARBINARY(16) NULL,
  metadata_redacted JSON NULL,
  created_at DATETIME(6) NOT NULL,
  KEY ix_customer_security (customer_id,created_at),
  CONSTRAINT fk_security_customer FOREIGN KEY (customer_id) REFERENCES customers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE gift_card_regions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  country_code CHAR(2) NOT NULL UNIQUE,
  label VARCHAR(100) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE gift_card_denominations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  brand_id BIGINT UNSIGNED NOT NULL,
  country_code CHAR(2) NOT NULL,
  card_format ENUM('ecode','physical','both') NOT NULL,
  face_currency CHAR(3) NOT NULL,
  face_value DECIMAL(38,18) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_gift_denomination (brand_id,country_code,card_format,face_currency,face_value),
  CONSTRAINT fk_gift_denom_brand FOREIGN KEY (brand_id) REFERENCES gift_card_brands(id),
  CONSTRAINT fk_gift_denom_currency FOREIGN KEY (face_currency) REFERENCES fiat_currencies(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE gift_card_trade_reviews (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  trade_id BIGINT UNSIGNED NOT NULL,
  admin_id BIGINT UNSIGNED NOT NULL,
  action ENUM('opened','approved','rejected','clarification_requested','resumed','secret_revealed') NOT NULL,
  reason VARCHAR(1000) NULL,
  expected_version INT UNSIGNED NOT NULL,
  created_at DATETIME(6) NOT NULL,
  KEY ix_trade_review_history (trade_id,created_at),
  CONSTRAINT fk_trade_review_trade FOREIGN KEY (trade_id) REFERENCES gift_card_trades(id),
  CONSTRAINT fk_trade_review_admin FOREIGN KEY (admin_id) REFERENCES admins(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE gift_card_trade_messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  trade_id BIGINT UNSIGNED NOT NULL,
  sender_type ENUM('customer','admin') NOT NULL,
  sender_id BIGINT UNSIGNED NOT NULL,
  message TEXT NOT NULL,
  created_at DATETIME(6) NOT NULL,
  KEY ix_trade_messages (trade_id,created_at),
  CONSTRAINT fk_trade_message_trade FOREIGN KEY (trade_id) REFERENCES gift_card_trades(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE referral_codes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id BIGINT UNSIGNED NOT NULL,
  code VARCHAR(40) NOT NULL UNIQUE,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME(6) NOT NULL,
  UNIQUE KEY uq_referral_owner (customer_id),
  CONSTRAINT fk_referral_code_customer FOREIGN KEY (customer_id) REFERENCES customers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE referral_attributions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  referred_customer_id BIGINT UNSIGNED NOT NULL UNIQUE,
  referrer_customer_id BIGINT UNSIGNED NOT NULL,
  referral_code_id BIGINT UNSIGNED NOT NULL,
  attributed_at DATETIME(6) NOT NULL,
  attribution_source VARCHAR(40) NOT NULL,
  state ENUM('pending','qualified','disqualified') NOT NULL,
  KEY ix_referral_owner (referrer_customer_id,attributed_at),
  CONSTRAINT fk_attribution_referred FOREIGN KEY (referred_customer_id) REFERENCES customers(id),
  CONSTRAINT fk_attribution_referrer FOREIGN KEY (referrer_customer_id) REFERENCES customers(id),
  CONSTRAINT fk_attribution_code FOREIGN KEY (referral_code_id) REFERENCES referral_codes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE referral_rewards (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  attribution_id BIGINT UNSIGNED NOT NULL,
  qualifying_reference VARCHAR(120) NOT NULL,
  amount DECIMAL(38,18) NOT NULL,
  currency CHAR(3) NOT NULL,
  state ENUM('pending','posted','reversed','disqualified') NOT NULL,
  ledger_transaction_id BIGINT UNSIGNED NULL,
  created_at DATETIME(6) NOT NULL,
  UNIQUE KEY uq_referral_qualifier (qualifying_reference),
  CONSTRAINT fk_reward_attribution FOREIGN KEY (attribution_id) REFERENCES referral_attributions(id),
  CONSTRAINT fk_reward_currency FOREIGN KEY (currency) REFERENCES fiat_currencies(code),
  CONSTRAINT fk_reward_ledger FOREIGN KEY (ledger_transaction_id) REFERENCES ledger_transactions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE support_cases (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(26) NOT NULL UNIQUE,
  customer_id BIGINT UNSIGNED NOT NULL,
  transaction_reference VARCHAR(120) NULL,
  category VARCHAR(60) NOT NULL,
  subject VARCHAR(180) NOT NULL,
  state ENUM('open','assigned','waiting_customer','waiting_internal','resolved','closed') NOT NULL,
  priority ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
  assigned_admin_id BIGINT UNSIGNED NULL,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  KEY ix_support_queue (state,priority,updated_at),
  KEY ix_support_customer (customer_id,created_at),
  CONSTRAINT fk_support_customer FOREIGN KEY (customer_id) REFERENCES customers(id),
  CONSTRAINT fk_support_admin FOREIGN KEY (assigned_admin_id) REFERENCES admins(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE support_messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  case_id BIGINT UNSIGNED NOT NULL,
  sender_type ENUM('customer','admin','system') NOT NULL,
  sender_id BIGINT UNSIGNED NULL,
  body TEXT NOT NULL,
  visibility ENUM('customer_visible','internal_note') NOT NULL,
  created_at DATETIME(6) NOT NULL,
  KEY ix_support_messages (case_id,created_at),
  CONSTRAINT fk_support_message_case FOREIGN KEY (case_id) REFERENCES support_cases(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  principal_type ENUM('customer','admin') NOT NULL,
  principal_id BIGINT UNSIGNED NOT NULL,
  event_code VARCHAR(100) NOT NULL,
  title VARCHAR(180) NOT NULL,
  body VARCHAR(1000) NOT NULL,
  action_path VARCHAR(255) NULL,
  read_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL,
  KEY ix_notification_inbox (principal_type,principal_id,read_at,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE notification_deliveries (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  notification_id BIGINT UNSIGNED NOT NULL,
  channel ENUM('in_app','email','sms','push') NOT NULL,
  state ENUM('queued','sent','failed','suppressed') NOT NULL,
  provider_reference VARCHAR(180) NULL,
  attempt_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  last_error_code VARCHAR(100) NULL,
  delivered_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL,
  KEY ix_notification_delivery (state,created_at),
  CONSTRAINT fk_delivery_notification FOREIGN KEY (notification_id) REFERENCES notifications(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE content_documents (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(120) NOT NULL UNIQUE,
  content_type VARCHAR(60) NOT NULL,
  published_revision_id BIGINT UNSIGNED NULL,
  state ENUM('draft','published','archived') NOT NULL,
  updated_at DATETIME(6) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE content_revisions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  document_id BIGINT UNSIGNED NOT NULL,
  revision_number INT UNSIGNED NOT NULL,
  content_json JSON NOT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME(6) NOT NULL,
  UNIQUE KEY uq_content_revision (document_id,revision_number),
  CONSTRAINT fk_content_revision_doc FOREIGN KEY (document_id) REFERENCES content_documents(id),
  CONSTRAINT fk_content_revision_admin FOREIGN KEY (created_by) REFERENCES admins(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE content_documents
  ADD CONSTRAINT fk_content_published_revision
  FOREIGN KEY (published_revision_id) REFERENCES content_revisions(id);

-- Operational schema notes:
-- 1. Polymorphic principal references (sessions, MFA, notifications, audit) are
--    application-validated because a single FK cannot target two principal tables.
-- 2. Append-only ledger/audit tables require DB roles without UPDATE/DELETE grants;
--    service-level posting checks and reconciliation remain mandatory.
-- 3. Add trade-media count/purpose constraints in the application transaction.
-- 4. Add database triggers or restricted stored procedures only after deployment
--    privileges and migration strategy are confirmed.
