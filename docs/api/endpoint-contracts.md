# API v1 endpoint contracts — financial and identity workflows

This document expands the route inventory in `specifications/api-v1.md`. It defines the minimum request/response contract for the first implementation slices. All paths are relative to `/api/v1`.

## Common conventions

### Authentication
- Public endpoints require no session.
- Customer endpoints require a customer session and customer ownership checks.
- Admin endpoints require an admin session and a named permission.
- Webhooks use provider signature authentication, not browser sessions.
- Cookie-authenticated mutations require CSRF token validation.
- Admin financial decisions may require step-up MFA and maker-checker policy.

### Request headers
- `Accept: application/json`
- `Content-Type: application/json` for JSON requests; multipart for uploads.
- `Idempotency-Key: <opaque high-entropy key>` on financial create/decision commands.
- `X-CSRF-Token: <token>` on cookie-authenticated mutations.
- `X-Request-ID` is accepted only as a bounded correlation hint; server creates its own request ID if absent.

### Amount and time types
- All monetary amounts and rates are decimal strings, e.g. `"1250.50"`.
- ISO 4217 currency codes; asset/network codes come from server catalogue.
- Timestamps are RFC 3339 UTC strings.
- IDs are opaque strings or integers according to the final serialization policy; clients must not infer sequentiality.

## 1. Public endpoints

### GET /public/config
Returns public-safe feature flags, brand identity, default fiat, supported locale list, and customer OAuth provider names. Never returns secrets or internal admin flags.

### GET /public/currencies
Response data:
```json
{"items":[{"code":"NGN","symbol":"₦","precision":2,"active":true,"payout_enabled":true}],"default":"NGN","base_currency":"USD"}
```

### GET /public/market/ticker
Query: optional `fiat`, `assets[]`. Response includes asset, USD price, selected fiat equivalent, 24h change if source supports it, source, fetched_at, expires_at, is_stale. If source has no valid value, return an explicit unavailable/stale state; do not return zero as a fabricated price.

### POST /public/quotes/preview
Request:
```json
{"asset":"BTC","network":"bitcoin","amount":"0.025","fiat":"NGN"}
```
Response: indicative-only valuation, fee/spread breakdown, source timestamps and `executable:false`. Public previews do not create a financial obligation or address.

## 2. Authentication endpoints

### POST /auth/customer/oauth
Request contains provider authorization code, state, and PKCE verifier as required by selected provider. Server validates callback exchange and identity. Response creates customer session and returns customer-safe profile, MFA-required flag, and safe redirect path. Never accepts a role field.

### POST /auth/admin/login
Request: `{"identifier":"...","password":"..."}`. Response is either MFA challenge required or authenticated admin session. Generic failure response avoids account enumeration. Admin login is not available through customer OAuth.

### POST /auth/customer/mfa/verify and /auth/admin/mfa/verify
Request: `{"challenge_id":"...","code":"..."}`. Challenge is purpose-bound, short-lived, rate-limited, single-use. Successful verification rotates/establishes session and records security event.

### POST /auth/{customer|admin}/logout
CSRF-protected. Invalidates server-side session and cookie. Response has `{"logged_out":true}`.

## 3. Crypto deposit endpoints

### POST /customer/deposits/quotes
Request:
```json
{"asset":"BTC","network":"bitcoin","amount":"0.025","fiat":"NGN"}
```
Response:
```json
{"quote":{"id":"q_...","asset":"BTC","network":"bitcoin","amount":"0.025","base_currency":"USD","base_amount":"...","fiat":"NGN","gross_fiat":"...","fee":"...","net_fiat":"...","pricing_version":"...","expires_at":"2026-12-29T12:15:00Z"}}
```
Validates asset/network, customer eligibility, amount precision, min/max, feed freshness and margin. Quote is immutable and customer-bound.

### POST /customer/deposits
Headers: Idempotency-Key.
Request: `{"quote_id":"q_..."}`.
Response: deposit intent with state, asset/network, expected amount, address, QR payload, provider reference, expiry and network instructions. Address is returned only after provider assignment has been validated and persisted. If allocation is pending, return an explicit pending state without inventing an address.

### GET /customer/deposits
Filters: state, asset, network, created_from, created_to, cursor, limit. Returns only the authenticated customer's intents.

### GET /customer/deposits/{id}
Returns intent, immutable quote summary, masked address where policy requires, observed transfer(s), confirmation state, status timeline and customer-safe exception explanation.

### POST /admin/deposits/{id}/reconcile
Permission: `deposits.reconcile`. Idempotent command that schedules or executes a provider reconciliation. It does not manually confirm a transfer.

### POST /admin/deposits/{id}/resolve-exception
Permission: `deposits.exception.resolve`, step-up MFA, reason and evidence required. May classify/refund/return an exception to monitoring according to policy. It cannot manufacture provider evidence or bypass ledger invariants.

## 4. Gift-card endpoints

### GET /customer/gift-card-catalogue
Returns enabled brand, region, format and denomination options with safe display metadata.

### POST /customer/gift-card-quotes
Request:
```json
{"brand_id":"brand_...","country_code":"US","format":"physical","face_currency":"USD","face_value":"100"}
```
Response contains quote ID, matched pricing rule version, USD base amount, fiat gross/fee/net, expiry, and TTL. Quote lock starts on server creation.

### POST /customer/gift-card-trades
Headers: Idempotency-Key.
Request:
```json
{"quote_id":"gcq_...","submission":{"format":"ecode","code":"...","pin":"..."}}
```
For physical cards, submission omits code and references already-uploaded media IDs:
```json
{"quote_id":"gcq_...","submission":{"format":"physical","media":[{"media_id":"m_1","purpose":"front"},{"media_id":"m_2","purpose":"back"},{"media_id":"m_3","purpose":"receipt"}]}}
```
Server verifies quote ownership/expiry, catalogue state, format-specific requirements, media ownership and idempotency. Sensitive code/PIN is encrypted before persistence and never echoed.

### POST /customer/gift-card-trades/{id}/media
Multipart upload. Accepts one file per request; repeated uploads are permitted within configured per-trade count and size limits. Required metadata: purpose (front/back/receipt/other). Response returns media ID and safe preview metadata, never storage path.

### POST /customer/gift-card-trades/{id}/clarifications
Request: customer message and optional new media IDs. Only allowed while clarification is requested. Creates a message and returns trade to resubmitted/queued state according to workflow.

### Admin gift-card decisions
- `POST /admin/gift-card-trades/{id}/approve`: permission `gift_cards.approve`; requires reason, expected version, and optional customer-accepted replacement quote ID.
- `POST /admin/gift-card-trades/{id}/reject`: permission `gift_cards.reject`; requires reason and expected version.
- `POST /admin/gift-card-trades/{id}/clarification`: permission `gift_cards.review`; requires customer-visible prompt and expected version.
- `GET /admin/gift-card-trades/{id}`: returns review-safe detail; sensitive code reveal is a separate audited action with `gift_cards.secret.reveal`.

## 5. Bank account and withdrawal endpoints

### GET /customer/bank-accounts
Returns own bank accounts with masked number, bank, beneficiary, verification and active status.

### POST /customer/bank-accounts
Request includes bank identifier and account number. Server resolves beneficiary using configured verification adapter; account number is encrypted and only last digits are returned. No unverified account is withdrawal-eligible.

### POST /customer/bank-accounts/{id}/verify
Purpose-bound verification step if required by selected rail. Does not allow a customer to set their own account as verified.

### DELETE /customer/bank-accounts/{id}
Deactivates the account; does not erase historical payout snapshots. Reject if policy prevents deactivation during active payout processing.

### POST /customer/withdrawals
Headers: Idempotency-Key.
Request:
```json
{"bank_account_id":"ba_...","currency":"NGN","amount":"25000.00"}
```
Server locks the customer's ledger account, checks available balance, limits, bank whitelist, fees, and currency payout enablement, then reserves funds and creates request atomically.

### POST /customer/withdrawals/{id}/cancel
Only cancellable pre-processing states. Releases reservation exactly once.

### POST /admin/withdrawals/{id}/approve
Permission `withdrawals.approve`, step-up MFA as required. Requires expected version and reason. Maker-checker separation enforced by server policy.

### POST /admin/withdrawals/{id}/reject
Permission `withdrawals.reject`, expected version and reason. Releases reserved funds atomically.

### POST /admin/withdrawals/{id}/reconcile
Permission `withdrawals.reconcile`. Records evidence and reconciles provider/treasury status. Unknown payout outcome remains unresolved; do not resubmit blindly.

## 6. Ledger and transaction history

### GET /customer/balances
Returns per-currency available, reserved, pending and total derived balances, with `as_of` and projection version.

### GET /customer/transactions
Filters: type, status, currency, asset, date range, reference, cursor, limit. Customer ownership is mandatory.

### GET /admin/ledger/entries
Permission `ledger.read`. Filtered, paginated ledger entries; sensitive account identifiers are masked by default.

### GET /admin/ledger/reconciliation
Permission `ledger.reconcile`. Returns imbalances, orphaned domain references, duplicate attempts, and projection drift. Read-only by default; repair requires a separate audited command.

## 7. Webhook contract

### POST /webhooks/v1/fystack
- Read raw request bytes before JSON parsing.
- Verify signature, timestamp, replay window, content type and size.
- Validate event ID and provider account identity.
- Persist durable inbox record with unique provider/event ID.
- Return 2xx after durable acceptance; duplicate valid events also return 2xx.
- Invalid signature returns 401/403; invalid schema returns 400; persistence failure returns 5xx so provider can retry.
- Processing is asynchronous and idempotent. Webhook handler does not directly post customer ledger entries.

## 8. Audit contract

Each state-changing operation records actor type/id, action, target, reason, correlation ID, IP/device context, before/after redacted values, and timestamp. Audit writes occur in the same transaction as the state transition when possible. Sensitive values are never included.
