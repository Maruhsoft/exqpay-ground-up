# Customer–admin feature wiring matrix

Every customer-facing financial or account action must have a defined administrative owner, queue/configuration path, and auditable outcome. Role-exclusive capabilities are explicitly marked **N/A** for the opposite role.

| Domain | Customer capability / endpoint family | Admin capability / endpoint family | Shared records and invariants |
|---|---|---|---|
| Authentication | Customer OAuth, MFA, sessions: `/auth/customer/*` | Admin login, MFA, sessions: `/auth/admin/*` | Separate principals, guards, session scopes, audit events; no role crossover |
| Public content | Read public pages, ticker, calculator: `/public/*` | Manage content revisions: `/admin/content/*` | Validated JSON schema, revision history, public-safe projection |
| Fiat currencies | Select/display supported fiat: `/public/currencies`, `/customer/preferences` | Add/disable/configure currency: `/admin/currencies/*` | Currency precision, display metadata, payout enablement, audit |
| Price/rates | Read indicative and locked quotes: `/quotes/*` | Configure sources, margins, fees, locks: `/admin/pricing/*` | USD base, decimal arithmetic, freshness, effective version |
| Crypto deposit | Create intent, get address, view status: `/customer/deposits/*` | Monitor/reconcile/configure: `/admin/deposits/*` | Fystack address, provider events, idempotency, confirmation policy, ledger |
| Gift cards | Quote, submit, upload, view/respond: `/customer/gift-cards/*` | Catalogue, review, decide, clarify: `/admin/gift-cards/*` | Trade, quote snapshot, private media, review history, settlement |
| Bank whitelist | Add/verify/deactivate bank account: `/customer/bank-accounts/*` | Review exceptions/manage verification policy: `/admin/bank-accounts/*` | Verified beneficiary, change re-verification, immutable verification events |
| Withdrawal | Request/cancel eligible withdrawal: `/customer/withdrawals/*` | Review/approve/reject/reconcile: `/admin/withdrawals/*` | Ledger reservation, payout instruction, idempotency, audit |
| Ledger/history | Read own balances and transactions: `/customer/ledger/*` | Read financial ledger and reconcile: `/admin/ledger/*` | Append-only double-entry postings; no direct balance mutation |
| Referrals | Link, attribution, activity, rewards: `/customer/referrals/*` | Rules, abuse review, reward control: `/admin/referrals/*` | Attribution policy, qualifying event, reward ledger postings |
| Notifications | Read/manage own notifications: `/customer/notifications/*` | Templates, delivery health, event inspection: `/admin/notifications/*` | Event IDs, delivery attempts, preferences |
| Support | Open/reply/view own cases: `/customer/support/*` | Queue, assign, reply, close: `/admin/support/*` | Case ownership, linked transaction, message audit |
| Profile/media | Edit profile/avatar: `/customer/profile/*` | Manage platform/brand media: `/admin/media/*` | Media metadata, ownership, MIME validation, private/public policy |
| Security/audit | Own sessions/security history: `/customer/security/*` | Global audit/security controls: `/admin/audit/*`, `/admin/security/*` | Append-only events, actor, IP/device, correlation ID |
| Admin-only operations | **N/A** | Roles, permissions, treasury, system settings: `/admin/*` | Admin RBAC, dual control, audit |
| Customer-only preferences | Preferences and own profile: `/customer/*` | **N/A** except permitted support/read-only oversight | Customer ownership and privacy boundary |

## Required lifecycle wiring

- **Crypto:** customer intent → provider address allocation → provider webhook/polling → admin monitoring/exception queue → evidence-based confirmation → ledger settlement → customer status/notification.
- **Gift card:** customer quote/submission/media → admin review/clarification/decision → ledger settlement or rejection → customer status/notification.
- **Withdrawal:** customer verified beneficiary/request → ledger reserve → admin decision → payout instruction/reconciliation → ledger finalization/release → customer status/notification.
- **Referral:** customer attribution → qualifying finalized transaction → admin fraud oversight → ledger reward → customer activity/notification.

## Contract rule

A feature is not considered complete until both sides are mapped, its state transitions and authorization are specified, its API contract is defined, and its success/failure/exception notifications are covered.
