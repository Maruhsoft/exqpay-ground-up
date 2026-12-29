-- Exqpay v2 physical schema draft
-- MySQL 8.0+, InnoDB, utf8mb4, UTC timestamps.
-- Draft for specification review; do not apply to production.
-- All monetary/rate columns are DECIMAL. Application arithmetic uses BCMath strings.

CREATE TABLE customers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(26) NOT NULL UNIQUE,
  email VARCHAR(254) NULL,
  email_normalized VARCHAR(254) NULL,
  display_name VARCHAR(120) NOT NULL,
  phone_e164 VARCHAR(20) NULL,
  status ENUM('pending','active','suspended','closed') NOT NULL DEFAULT 'pending',
  email_verified_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  UNIQUE KEY uq_customer_email (email_normalized),
  KEY ix_customer_status_created (status,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE customer_oauth_identities (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id BIGINT UNSIGNED NOT NULL,
  provider VARCHAR(40) NOT NULL,
  issuer VARCHAR(255) NOT NULL,
  subject VARCHAR(255) NOT NULL,
  email_at_provider VARCHAR(254) NULL,
  created_at DATETIME(6) NOT NULL,
  UNIQUE KEY uq_oauth_subject (provider,issuer,subject),
  KEY ix_oauth_customer (customer_id),
  CONSTRAINT fk_oauth_customer FOREIGN KEY (customer_id) REFERENCES customers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE admins (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(26) NOT NULL UNIQUE,
  username VARCHAR(80) NOT NULL,
  email VARCHAR(254) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  status ENUM('active','suspended','disabled') NOT NULL DEFAULT 'active',
  mfa_required TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  UNIQUE KEY uq_admin_username (username),
  UNIQUE KEY uq_admin_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE roles (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(60) NOT NULL UNIQUE,
  label VARCHAR(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE permissions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(100) NOT NULL UNIQUE,
  description VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE admin_role_assignments (
  admin_id BIGINT UNSIGNED NOT NULL,
  role_id BIGINT UNSIGNED NOT NULL,
  assigned_by BIGINT UNSIGNED NULL,
  assigned_at DATETIME(6) NOT NULL,
  PRIMARY KEY (admin_id,role_id),
  CONSTRAINT fk_ara_admin FOREIGN KEY (admin_id) REFERENCES admins(id),
  CONSTRAINT fk_ara_role FOREIGN KEY (role_id) REFERENCES roles(id),
  CONSTRAINT fk_ara_actor FOREIGN KEY (assigned_by) REFERENCES admins(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE role_permissions (
  role_id BIGINT UNSIGNED NOT NULL,
  permission_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (role_id,permission_id),
  CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles(id),
  CONSTRAINT fk_rp_permission FOREIGN KEY (permission_id) REFERENCES permissions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE sessions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  principal_type ENUM('customer','admin') NOT NULL,
  principal_id BIGINT UNSIGNED NOT NULL,
  session_hash BINARY(32) NOT NULL UNIQUE,
  ip_address VARBINARY(16) NULL,
  user_agent_hash BINARY(32) NULL,
  mfa_verified_at DATETIME(6) NULL,
  last_seen_at DATETIME(6) NOT NULL,
  expires_at DATETIME(6) NOT NULL,
  revoked_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL,
  KEY ix_session_principal (principal_type,principal_id,revoked_at),
  KEY ix_session_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE fiat_currencies (
  code CHAR(3) PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  symbol VARCHAR(12) NOT NULL,
  decimal_places TINYINT UNSIGNED NOT NULL,
  locale VARCHAR(20) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  payout_enabled TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE assets (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20) NOT NULL UNIQUE,
  name VARCHAR(80) NOT NULL,
  asset_type ENUM('crypto','fiat') NOT NULL,
  decimals TINYINT UNSIGNED NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE asset_networks (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  asset_id BIGINT UNSIGNED NOT NULL,
  network_code VARCHAR(60) NOT NULL,
  chain_id VARCHAR(100) NULL,
  token_identifier VARCHAR(160) NULL,
  address_format VARCHAR(100) NULL,
  requires_memo TINYINT(1) NOT NULL DEFAULT 0,
  min_deposit DECIMAL(38,18) NULL,
  max_deposit DECIMAL(38,18) NULL,
  confirmation_policy JSON NOT NULL,
  provider_code VARCHAR(40) NOT NULL,
  is_enabled TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_asset_network (asset_id,network_code,token_identifier),
  CONSTRAINT fk_network_asset FOREIGN KEY (asset_id) REFERENCES assets(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE price_feed_snapshots (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  source_code VARCHAR(60) NOT NULL,
  base_code VARCHAR(20) NOT NULL,
  quote_code VARCHAR(20) NOT NULL,
  price DECIMAL(38,18) NOT NULL,
  fetched_at DATETIME(6) NOT NULL,
  expires_at DATETIME(6) NOT NULL,
  source_payload_hash BINARY(32) NULL,
  status ENUM('fresh','stale','invalid') NOT NULL,
  KEY ix_price_pair_time (base_code,quote_code,fetched_at),
  KEY ix_price_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE pricing_rules (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rule_code VARCHAR(100) NOT NULL,
  product_type ENUM('crypto_sale','gift_card_sale','withdrawal') NOT NULL,
  dimensions JSON NOT NULL,
  spread_bps INT NOT NULL DEFAULT 0,
  fee_bps INT NOT NULL DEFAULT 0,
  fixed_fee DECIMAL(38,18) NOT NULL DEFAULT 0,
  minimum_margin_bps INT NOT NULL DEFAULT 0,
  effective_from DATETIME(6) NOT NULL,
  effective_until DATETIME(6) NULL,
  version INT UNSIGNED NOT NULL,
  status ENUM('draft','active','retired') NOT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME(6) NOT NULL,
  UNIQUE KEY uq_pricing_version (rule_code,version),
  KEY ix_pricing_effective (product_type,status,effective_from,effective_until),
  CONSTRAINT fk_pricing_admin FOREIGN KEY (created_by) REFERENCES admins(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE quotes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(26) NOT NULL UNIQUE,
  customer_id BIGINT UNSIGNED NOT NULL,
  purpose ENUM('crypto_sale','gift_card_sale','withdrawal') NOT NULL,
  product_snapshot JSON NOT NULL,
  input_amount DECIMAL(38,18) NOT NULL,
  input_currency VARCHAR(20) NOT NULL,
  usd_amount DECIMAL(38,18) NOT NULL,
  fiat_currency CHAR(3) NOT NULL,
  gross_fiat DECIMAL(38,18) NOT NULL,
  fee_fiat DECIMAL(38,18) NOT NULL,
  net_fiat DECIMAL(38,18) NOT NULL,
  pricing_rule_id BIGINT UNSIGNED NOT NULL,
  price_snapshot_id BIGINT UNSIGNED NULL,
  fx_snapshot_id BIGINT UNSIGNED NULL,
  state ENUM('issued','accepted','expired','consumed','cancelled') NOT NULL,
  expires_at DATETIME(6) NOT NULL,
  accepted_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL,
  KEY ix_quote_customer_time (customer_id,created_at),
  KEY ix_quote_expiry_state (state,expires_at),
  CONSTRAINT fk_quote_customer FOREIGN KEY (customer_id) REFERENCES customers(id),
  CONSTRAINT fk_quote_rule FOREIGN KEY (pricing_rule_id) REFERENCES pricing_rules(id),
  CONSTRAINT fk_quote_price FOREIGN KEY (price_snapshot_id) REFERENCES price_feed_snapshots(id),
  CONSTRAINT fk_quote_fx FOREIGN KEY (fx_snapshot_id) REFERENCES price_feed_snapshots(id),
  CONSTRAINT fk_quote_currency FOREIGN KEY (fiat_currency) REFERENCES fiat_currencies(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE idempotency_records (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  principal_type ENUM('customer','admin','provider','system') NOT NULL,
  principal_key VARCHAR(100) NOT NULL,
  operation VARCHAR(120) NOT NULL,
  idempotency_key VARCHAR(128) NOT NULL,
  request_hash BINARY(32) NOT NULL,
  state ENUM('processing','completed','failed') NOT NULL,
  response_status SMALLINT UNSIGNED NULL,
  response_body JSON NULL,
  created_at DATETIME(6) NOT NULL,
  expires_at DATETIME(6) NOT NULL,
  UNIQUE KEY uq_idempotency_scope (principal_type,principal_key,operation,idempotency_key),
  KEY ix_idempotency_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE deposit_intents (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(26) NOT NULL UNIQUE,
  customer_id BIGINT UNSIGNED NOT NULL,
  quote_id BIGINT UNSIGNED NOT NULL UNIQUE,
  asset_network_id BIGINT UNSIGNED NOT NULL,
  expected_amount DECIMAL(38,18) NOT NULL,
  receiving_address VARCHAR(255) NULL,
  memo_tag VARCHAR(160) NULL,
  provider_code VARCHAR(40) NOT NULL,
  provider_reference VARCHAR(160) NULL,
  state VARCHAR(40) NOT NULL,
  expires_at DATETIME(6) NOT NULL,
  version INT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  UNIQUE KEY uq_provider_intent (provider_code,provider_reference),
  KEY ix_deposit_customer_state (customer_id,state,created_at),
  KEY ix_deposit_address (asset_network_id,receiving_address),
  CONSTRAINT fk_deposit_customer FOREIGN KEY (customer_id) REFERENCES customers(id),
  CONSTRAINT fk_deposit_quote FOREIGN KEY (quote_id) REFERENCES quotes(id),
  CONSTRAINT fk_deposit_network FOREIGN KEY (asset_network_id) REFERENCES asset_networks(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE provider_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  provider_code VARCHAR(40) NOT NULL,
  external_event_id VARCHAR(180) NOT NULL,
  event_type VARCHAR(100) NOT NULL,
  payload_hash BINARY(32) NOT NULL,
  encrypted_payload MEDIUMBLOB NULL,
  signature_valid TINYINT(1) NOT NULL,
  processing_state ENUM('received','processing','processed','failed','ignored') NOT NULL,
  received_at DATETIME(6) NOT NULL,
  processed_at DATETIME(6) NULL,
  UNIQUE KEY uq_provider_event (provider_code,external_event_id),
  KEY ix_provider_event_state (processing_state,received_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE chain_transfers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  deposit_intent_id BIGINT UNSIGNED NULL,
  provider_code VARCHAR(40) NOT NULL,
  network_code VARCHAR(60) NOT NULL,
  tx_hash VARCHAR(180) NOT NULL,
  output_index VARCHAR(80) NOT NULL DEFAULT '',
  asset_code VARCHAR(20) NOT NULL,
  token_identifier VARCHAR(160) NOT NULL DEFAULT '',
  receiving_address VARCHAR(255) NOT NULL,
  amount DECIMAL(38,18) NOT NULL,
  confirmations INT UNSIGNED NOT NULL DEFAULT 0,
  chain_state ENUM('observed','confirming','confirmed','reorged','rejected') NOT NULL,
  first_seen_at DATETIME(6) NOT NULL,
  last_seen_at DATETIME(6) NOT NULL,
  UNIQUE KEY uq_chain_transfer (provider_code,network_code,tx_hash,output_index,token_identifier),
  KEY ix_transfer_intent (deposit_intent_id),
  KEY ix_transfer_address (network_code,receiving_address),
  CONSTRAINT fk_transfer_intent FOREIGN KEY (deposit_intent_id) REFERENCES deposit_intents(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE gift_card_brands (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(80) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL,
  logo_media_id BIGINT UNSIGNED NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE gift_card_trades (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(26) NOT NULL UNIQUE,
  customer_id BIGINT UNSIGNED NOT NULL,
  quote_id BIGINT UNSIGNED NOT NULL UNIQUE,
  brand_id BIGINT UNSIGNED NOT NULL,
  country_code CHAR(2) NOT NULL,
  card_format ENUM('ecode','physical') NOT NULL,
  face_currency CHAR(3) NOT NULL,
  face_value DECIMAL(38,18) NOT NULL,
  encrypted_secret MEDIUMBLOB NULL,
  secret_key_version SMALLINT UNSIGNED NULL,
  state VARCHAR(40) NOT NULL,
  reviewer_admin_id BIGINT UNSIGNED NULL,
  decision_reason VARCHAR(1000) NULL,
  version INT UNSIGNED NOT NULL DEFAULT 1,
  submitted_at DATETIME(6) NOT NULL,
  decided_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  KEY ix_trade_customer_state (customer_id,state,created_at),
  KEY ix_trade_review_queue (state,submitted_at),
  CONSTRAINT fk_trade_customer FOREIGN KEY (customer_id) REFERENCES customers(id),
  CONSTRAINT fk_trade_quote FOREIGN KEY (quote_id) REFERENCES quotes(id),
  CONSTRAINT fk_trade_brand FOREIGN KEY (brand_id) REFERENCES gift_card_brands(id),
  CONSTRAINT fk_trade_reviewer FOREIGN KEY (reviewer_admin_id) REFERENCES admins(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE media_objects (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(26) NOT NULL UNIQUE,
  owner_type ENUM('customer','admin','system') NOT NULL,
  owner_id BIGINT UNSIGNED NULL,
  purpose VARCHAR(40) NOT NULL,
  storage_key VARCHAR(255) NOT NULL UNIQUE,
  original_filename VARCHAR(190) NOT NULL,
  detected_mime VARCHAR(100) NOT NULL,
  byte_size BIGINT UNSIGNED NOT NULL,
  width_px INT UNSIGNED NULL,
  height_px INT UNSIGNED NULL,
  sha256 BINARY(32) NOT NULL,
  scan_state ENUM('pending','clean','quarantined','rejected') NOT NULL,
  visibility ENUM('private','public') NOT NULL DEFAULT 'private',
  created_at DATETIME(6) NOT NULL,
  KEY ix_media_owner (owner_type,owner_id,purpose),
  KEY ix_media_scan (scan_state,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE gift_card_trade_media (
  trade_id BIGINT UNSIGNED NOT NULL,
  media_id BIGINT UNSIGNED NOT NULL,
  purpose ENUM('front','back','receipt','other') NOT NULL,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (trade_id,media_id),
  CONSTRAINT fk_trade_media_trade FOREIGN KEY (trade_id) REFERENCES gift_card_trades(id),
  CONSTRAINT fk_trade_media_media FOREIGN KEY (media_id) REFERENCES media_objects(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE customer_bank_accounts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(26) NOT NULL UNIQUE,
  customer_id BIGINT UNSIGNED NOT NULL,
  currency CHAR(3) NOT NULL,
  bank_code VARCHAR(40) NOT NULL,
  encrypted_account_number VARBINARY(512) NOT NULL,
  account_last4 CHAR(4) NOT NULL,
  beneficiary_name VARCHAR(160) NOT NULL,
  verification_state ENUM('pending','verified','failed','revoked') NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  verified_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  KEY ix_bank_customer_state (customer_id,verification_state,is_active),
  CONSTRAINT fk_bank_customer FOREIGN KEY (customer_id) REFERENCES customers(id),
  CONSTRAINT fk_bank_currency FOREIGN KEY (currency) REFERENCES fiat_currencies(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE withdrawals (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(26) NOT NULL UNIQUE,
  customer_id BIGINT UNSIGNED NOT NULL,
  bank_account_id BIGINT UNSIGNED NOT NULL,
  destination_snapshot JSON NOT NULL,
  currency CHAR(3) NOT NULL,
  gross_amount DECIMAL(38,18) NOT NULL,
  fee_amount DECIMAL(38,18) NOT NULL,
  net_amount DECIMAL(38,18) NOT NULL,
  state VARCHAR(40) NOT NULL,
  idempotency_record_id BIGINT UNSIGNED NOT NULL UNIQUE,
  version INT UNSIGNED NOT NULL DEFAULT 1,
  requested_at DATETIME(6) NOT NULL,
  decided_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  KEY ix_withdrawal_queue (state,requested_at),
  KEY ix_withdrawal_customer (customer_id,created_at),
  CONSTRAINT fk_withdrawal_customer FOREIGN KEY (customer_id) REFERENCES customers(id),
  CONSTRAINT fk_withdrawal_bank FOREIGN KEY (bank_account_id) REFERENCES customer_bank_accounts(id),
  CONSTRAINT fk_withdrawal_currency FOREIGN KEY (currency) REFERENCES fiat_currencies(code),
  CONSTRAINT fk_withdrawal_idempotency FOREIGN KEY (idempotency_record_id) REFERENCES idempotency_records(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE payout_instructions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  withdrawal_id BIGINT UNSIGNED NOT NULL UNIQUE,
  provider_code VARCHAR(40) NOT NULL,
  provider_idempotency_key VARCHAR(128) NOT NULL,
  external_reference VARCHAR(180) NULL,
  state ENUM('created','submitted','unknown','paid','failed','reversed') NOT NULL,
  submitted_at DATETIME(6) NULL,
  reconciled_at DATETIME(6) NULL,
  evidence JSON NULL,
  UNIQUE KEY uq_payout_provider_key (provider_code,provider_idempotency_key),
  CONSTRAINT fk_payout_withdrawal FOREIGN KEY (withdrawal_id) REFERENCES withdrawals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE ledger_accounts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_code VARCHAR(120) NOT NULL,
  owner_type ENUM('customer','platform','treasury','provider') NOT NULL,
  owner_id BIGINT UNSIGNED NULL,
  currency CHAR(3) NOT NULL,
  account_class ENUM('asset','liability','equity','revenue','expense') NOT NULL,
  status ENUM('active','closed') NOT NULL DEFAULT 'active',
  UNIQUE KEY uq_ledger_account (account_code,owner_type,owner_id,currency),
  KEY ix_ledger_owner (owner_type,owner_id,currency),
  CONSTRAINT fk_ledger_currency FOREIGN KEY (currency) REFERENCES fiat_currencies(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE ledger_transactions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(26) NOT NULL UNIQUE,
  business_type VARCHAR(60) NOT NULL,
  business_reference VARCHAR(120) NOT NULL,
  idempotency_record_id BIGINT UNSIGNED NULL,
  state ENUM('pending','posted','reversed') NOT NULL,
  description VARCHAR(255) NOT NULL,
  reversal_of BIGINT UNSIGNED NULL,
  created_at DATETIME(6) NOT NULL,
  posted_at DATETIME(6) NULL,
  UNIQUE KEY uq_ledger_business (business_type,business_reference),
  UNIQUE KEY uq_ledger_idempotency (idempotency_record_id),
  KEY ix_ledger_created (created_at),
  CONSTRAINT fk_ledger_reversal FOREIGN KEY (reversal_of) REFERENCES ledger_transactions(id),
  CONSTRAINT fk_ledger_tx_idempotency FOREIGN KEY (idempotency_record_id) REFERENCES idempotency_records(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE ledger_entries (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ledger_transaction_id BIGINT UNSIGNED NOT NULL,
  ledger_account_id BIGINT UNSIGNED NOT NULL,
  currency CHAR(3) NOT NULL,
  side ENUM('debit','credit') NOT NULL,
  amount DECIMAL(38,18) NOT NULL,
  entry_sequence SMALLINT UNSIGNED NOT NULL,
  created_at DATETIME(6) NOT NULL,
  UNIQUE KEY uq_ledger_entry_sequence (ledger_transaction_id,entry_sequence),
  KEY ix_ledger_account_time (ledger_account_id,created_at),
  CONSTRAINT fk_entry_transaction FOREIGN KEY (ledger_transaction_id) REFERENCES ledger_transactions(id),
  CONSTRAINT fk_entry_account FOREIGN KEY (ledger_account_id) REFERENCES ledger_accounts(id),
  CONSTRAINT fk_entry_currency FOREIGN KEY (currency) REFERENCES fiat_currencies(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE audit_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor_type ENUM('customer','admin','provider','system') NOT NULL,
  actor_id BIGINT UNSIGNED NULL,
  action_code VARCHAR(120) NOT NULL,
  target_type VARCHAR(80) NOT NULL,
  target_id VARCHAR(120) NOT NULL,
  reason VARCHAR(1000) NULL,
  before_redacted JSON NULL,
  after_redacted JSON NULL,
  ip_address VARBINARY(16) NULL,
  user_agent_hash BINARY(32) NULL,
  correlation_id CHAR(26) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  KEY ix_audit_target (target_type,target_id,created_at),
  KEY ix_audit_actor (actor_type,actor_id,created_at),
  KEY ix_audit_action_time (action_code,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE outbox_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  event_id CHAR(26) NOT NULL UNIQUE,
  aggregate_type VARCHAR(80) NOT NULL,
  aggregate_id VARCHAR(120) NOT NULL,
  event_type VARCHAR(120) NOT NULL,
  payload JSON NOT NULL,
  state ENUM('pending','processing','delivered','failed') NOT NULL DEFAULT 'pending',
  attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  available_at DATETIME(6) NOT NULL,
  delivered_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL,
  KEY ix_outbox_delivery (state,available_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Additional schema families to define in follow-up DDL:
-- MFA/recovery codes, login attempts, verification events, gift-card region/format
-- catalogue, trade reviews/clarifications/messages, referral attribution/rewards,
-- support cases/messages, notifications/deliveries/preferences, content documents/
-- revisions, rate-change approvals, payout reconciliation, and customer profile media.
-- Ledger balance equality and append-only behavior require transactional service
-- checks plus DB permissions/triggers; MySQL CHECK constraints alone cannot enforce
-- aggregate debit/credit equality across rows.
