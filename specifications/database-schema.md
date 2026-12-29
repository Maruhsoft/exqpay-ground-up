# Database schema (logical baseline)

MySQL 8 / InnoDB / utf8mb4. Use UTC timestamps. Exact DDL, indexes, constraints, retention, and migration ordering must be finalized before implementation.

## Identity and security
- `customers`: customer identity, normalized email/phone where applicable, status, profile fields, timestamps.
- `customer_oauth_identities`: provider, issuer, subject, customer_id; unique(provider, issuer, subject).
- `admins`: username/email, password_hash, status, MFA state.
- `roles`, `permissions`, `admin_role_assignments`, `role_permissions`.
- `mfa_methods`, `mfa_recovery_codes`, `sessions`, `login_attempts`, `security_events`.
- Separate customer/admin session guards and identifiers.

## Pricing and catalogue
- `fiat_currencies`: ISO code, symbol, precision, locale, active and payout-enabled flags.
- `assets`, `asset_networks`: supported crypto assets and explicit network/token contract metadata.
- `price_feed_snapshots`: source, pair, decimal price, fetched_at, expires_at, status.
- `pricing_rules`: asset/card category, spread, fee, bounds, effective window, version, actor.
- `quotes`: owner, purpose, input amount, USD base amount, fiat code/amount, fee, rate snapshot, pricing version, expiry, state.
- `gift_card_brands`, `gift_card_regions`, `gift_card_denominations`, `gift_card_formats`.

## Crypto deposit
- `deposit_intents`: customer, asset/network, quote, expected amount, unique receiving address, provider reference, expiry, state, idempotency key.
- `provider_events`: provider, external event ID, raw payload hash, received_at, signature status, processing state; unique(provider, external_event_id).
- `chain_transfers`: provider transfer reference, tx hash, address, asset/network, amount, confirmations, first/last observed, status; unique provider/network/tx identity as supported.
- `deposit_reconciliations`: intent, transfer, result, evidence, actor/system, timestamp.

## Gift-card trades
- `gift_card_trades`: customer, brand/region/format, quote, declared denomination, e-code encrypted reference or protected secret, state, decision reason, reviewer.
- `media_objects`: storage key, owner, purpose, detected MIME, size, checksum, scan status, visibility, metadata.
- `gift_card_trade_media`: trade, media object, media purpose (front/back/receipt/other), ordering.
- `trade_reviews`, `trade_clarifications`, `trade_messages`.

## Bank accounts and withdrawals
- `banks`, `customer_bank_accounts`: customer, bank, encrypted account number, masked account number, beneficiary, verification status, verified_at, active state.
- `bank_account_verification_events`.
- `withdrawals`: customer, bank account, fiat, gross/fee/net amounts, state, idempotency key, reservation reference, payout reference.
- `payout_instructions`: withdrawal, rail/provider, idempotency, amount, state, external reference, reconciliation data.

## Financial ledger
- `ledger_accounts`: owner/type/currency and account classification.
- `ledger_transactions`: business reference, type, status, idempotency key, created_at, posted_at.
- `ledger_entries`: transaction, account, currency, debit/credit side, positive decimal amount, sequence; append-only.
- `ledger_reservations` or balanced reserve/release accounts for pending withdrawal holds.
- Enforce per-transaction debit/credit equality per currency before posting. Posted entries cannot be updated or deleted. Corrections are compensating transactions.
- Derived balance projections may be cached, but must be rebuildable from posted ledger entries.

## Referrals, support, notifications, audit
- `referral_codes`, `referral_attributions`, `referral_rules`, `referral_rewards`.
- `support_cases`, `support_messages`, `support_assignments`.
- `notifications`, `notification_deliveries`, `notification_preferences`.
- `audit_events`: actor, actor type, action, target type/id, before/after redacted JSON, reason, IP, user-agent/device, correlation ID, created_at; append-only.
- `content_documents`, `content_revisions`.
- `system_settings` for non-secret configuration only; secrets remain in environment/secret manager.

## Required constraints and indexes
- Unique idempotency scope; unique provider event; unique OAuth identity; unique active address assignment per provider/network policy; unique referral attribution; unique ledger posting business reference.
- Foreign keys for ownership and relationship integrity.
- Index customer_id + created_at, state + created_at, provider reference, tx hash/network, quote expiry, audit actor/action/created_at, and queue filters.
- Use DECIMAL with documented precision/scale for stored amounts; all application calculations use BCMath strings.
- Sensitive fields encrypted at rest with key rotation plan; never store raw MFA secrets, OAuth tokens, or provider credentials in ordinary audit payloads.
