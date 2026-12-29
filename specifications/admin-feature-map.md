# Admin feature map

## 1. Admin identity and access
- Dedicated admin credential login at `POST /api/v1/auth/admin/login`.
- MFA required for privileged access; step-up MFA for sensitive actions.
- Separate admin principal, session namespace, authorization policy, and UI shell.
- Role-based permissions: owner/super-admin, operations, finance, compliance/support, and read-only auditor.
- OAuth customer accounts cannot authenticate as admins.

## 2. Operations dashboard
- Queue counts and aging for deposits, gift-card trades, withdrawals, disputes, and support.
- Exposure and reconciliation summaries, liquidity/treasury indicators, rate-feed health, provider health, and recent audit events.
- Dashboard values link to filtered operational queues; no action is authorized merely by dashboard visibility.

## 3. Crypto deposit operations
- List/search/filter deposit intents and provider events.
- Inspect asset/network, address assignment, quote, transfer observations, confirmations, provider references, and reconciliation status.
- Configure supported asset/network pairs, minimums, confirmation policy, quote duration, and operational availability.
- Retry safe provider lookups/reconciliation; deduplicate webhook and polling events.
- No manual proof upload workflow. Manual exception resolution requires evidence, reason, permission, and immutable audit trail; it cannot fabricate a chain transfer.

## 4. Gift-card operations
- Manage brands, regions, card formats, denominations, and supported status.
- Configure rate tables and quote-lock duration.
- Review submitted card details and multiple images in a controlled viewer.
- Approve, reject, request clarification, or mark duplicate/fraud suspected with mandatory reason.
- Configure pricing margins and prevent acceptance below configured minimum margin.
- Track each review decision and payout consequence.

## 5. Withdrawal and treasury operations
- Review withdrawal requests, verified beneficiary, risk flags, ledger availability, and reserved funds.
- Approve/reject with mandatory reason; approval creates a controlled payout instruction.
- Record provider/treasury payout reference and reconcile success/failure.
- Optional automated payout per supported currency and rail behind explicit enablement, limits, and provider adapter.
- Manage treasury balances and reconciliation records; do not treat an admin-entered number as customer ledger balance.

## 6. Currency and pricing
- Add, disable, and reorder supported fiat currencies; configure symbol, precision, locale, and payout availability.
- USD remains internal base currency.
- Configure crypto and gift-card margins, fees, rounding policy, and rate-lock durations.
- View feed source, fetched-at, cache age, stale state, and fallback policy.
- Every rate or pricing change records actor, old/new values, effective time, reason, and optional approval.

## 7. Customers and referrals
- Search customer profiles and view account status, KYC/risk flags where applicable, transaction history, sessions, and audit trail.
- Suspend/reactivate accounts with reason and scoped effect.
- Manage referral rules, eligibility, caps, fraud flags, and reward reversals through ledger entries.

## 8. Content and media
- Manage public JSON-backed content through validated schemas and revision history.
- Manage platform logos, favicons, customer avatars, gift-card brand images, and uploaded trade media.
- Media access is authorization checked; sensitive card images are never public or exposed by guessable URLs.

## 9. Security, audit, and configuration
- Search immutable audit events for sessions, IP/device changes, MFA, rate updates, admin decisions, payout actions, and configuration changes.
- Manage sessions, login throttles, MFA recovery, API keys/secrets metadata, webhook health, and operational feature flags.
- Secrets are environment-managed; admin UI never displays raw provider secrets after entry.
- Export operational reports with permission checks and audit records.
