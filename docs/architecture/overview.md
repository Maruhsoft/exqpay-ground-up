# Architecture overview

## Logical layers
1. **HTTP edge:** request ID, method/path normalization, content-type and size limits, security headers, origin/CSRF checks, throttling, route dispatch.
2. **API controllers:** parse validated DTOs, authenticate guard, authorize permission/ownership, invoke one application use case, serialize envelope.
3. **Application services:** orchestration and transaction boundaries for deposits, trades, withdrawals, quotes, ledger, referrals, and admin decisions.
4. **Domain:** state machines, value objects, pricing rules, ledger invariants, policies. No HTTP, SQL, or provider SDK dependencies.
5. **Ports/adapters:** PDO repositories, Fystack wallet adapter, price-feed adapters, OAuth adapters, bank verification/payout adapters, media storage, notifications, clock, ID generator.
6. **Persistence:** MySQL/InnoDB repositories and append-only financial/audit records.
7. **Frontend:** shared design system and feature registry, distinct customer/admin shells and auth guards, server-rendered public pages.

## Suggested code boundaries
`app/Http`, `app/Auth`, `app/Domain/`, `app/Application/`, `app/Infrastructure/`, `app/Policies/`, `app/Support/`, `public/api/v1/`, `public/assets/`, `resources/customer/`, `resources/admin/`, `resources/public/`, `storage/`, `database/migrations/`, `tests/`.

## Financial command transaction pattern
1. Authenticate and authorize.
2. Validate schema and idempotency key.
3. Begin DB transaction.
4. Lock relevant intent/account/quote rows with `SELECT ... FOR UPDATE`.
5. Recheck state, quote expiry, limits, balance, and pricing version.
6. Insert domain transition and ledger transaction/entries.
7. Verify debit/credit equality per currency.
8. Commit once; publish notifications/outbox events after durable commit.
9. Repeated request returns the original result; conflicting payload under same key returns 409.

## External integration pattern
- Define provider interfaces and normalized internal DTOs.
- Persist inbound webhook in durable inbox before acknowledging.
- Verify signatures against raw body, timestamp, and replay policy.
- Deduplicate by provider event ID and process asynchronously/retryably.
- Polling is a reconciliation fallback, not a competing source of duplicate credits.
- Provider outages must not corrupt state or silently expire a confirmed transfer.

## Frontend architecture
- Shared tokens, components, forms, tables, dialogs, notification patterns.
- Separate route trees, shells, navigation, state stores, and authorization policies for customer/admin.
- Central versioned feature-to-endpoint registry; role-exclusive endpoint branches are null for the opposite role.
- Feature modules own their views and API mapping; avoid giant page controllers.
- Live updates use event stream where available and bounded polling fallback with backoff.

## Public rendering
- PHP rendering engine maps route/slug to a page template and validated JSON content document.
- Content JSON controls copy, sections, links, and media references, not arbitrary executable HTML or PHP.
- Cache public projections and invalidate on published revision.
