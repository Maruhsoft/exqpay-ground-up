# Pricing and quote engine

## Canonical monetary model
- Internal base currency: USD.
- Customer-facing/payout currencies: configured fiat currencies, initially NGN.
- Crypto market prices are normalized to USD per asset unit.
- Fiat conversion is normalized as fiat units per USD, with source, timestamp and version.
- Gift-card rates are configured/derived in USD value per face-currency unit or another explicitly documented quote direction; convert to fiat only through the canonical FX snapshot.
- Amounts and rates are decimal strings processed with BCMath. No PHP float, JS binary float, or SQL floating-point type for financial values.

## Quote snapshot
A quote is immutable and contains:
- quote ID/reference, customer, purpose and product;
- input amount and input currency;
- asset/network or gift-card brand/country/format/face currency/denomination;
- USD base amount and source price/FX snapshots;
- gross fiat amount, fee components, spread/margin, net payout;
- precision and rounding policy version;
- pricing-rule version and source timestamps;
- created_at, expires_at, accepted_at, state.

The customer accepts a specific quote ID. The server rechecks ownership, state, expiry and product eligibility at submission. The quote is never recomputed in-place.

## Crypto sale valuation
1. Resolve asset/network configuration and asset precision.
2. Read a fresh cached asset/USD price snapshot.
3. Read a fresh cached USD/fiat FX snapshot.
4. Calculate gross USD value from validated asset quantity.
5. Apply platform spread/margin and fees according to the signed pricing rule.
6. Convert to selected fiat currency using the same captured FX snapshot.
7. Apply explicit rounding at defined points; preserve pre-rounded values for audit.
8. Persist quote snapshot with expiry.
9. On confirmed deposit, compare actual eligible amount against accepted quote policy. Define whether amount variance is accepted, prorated, or exceptioned; never silently use current market price after customer accepted a locked quote.

## Gift-card valuation
Gift-card price rules are keyed by brand, issuing country/region, physical/e-code format, face currency and optional denomination. A broad fallback rate must be explicitly enabled and visible in admin. The rate snapshot records exact matched rule. Rate changes affect new quotes only; submitted trades retain accepted quote.

## Feed cache and stale policy
- Feed adapters write normalized snapshots; customer reads never call third-party APIs directly.
- Cache TTL is per source/pair and configurable within safe bounds.
- Scheduler refreshes prices; request path may trigger a guarded refresh only if no fresh snapshot and policy allows.
- Return `fetched_at`, `expires_at`, `source`, `is_stale`, and `pricing_version`.
- Stale values are not presented as live. High-risk operations fail closed when quote freshness is required.
- Cache failures do not replace the last-known value silently; show explicit stale status.

## Margin protection
For every accepted trade, calculate projected revenue, customer payout, provider/network costs, treasury/FX costs, and fixed/percentage fees. Reject rules that produce negative gross margin or exceed configured risk bounds. Admin edits are validated before activation and audited with before/after values. A dual-approval workflow may be required for high-impact changes.

## Quote lock duration
- Crypto quote duration is configurable per asset/network and starts at server quote creation.
- Gift-card quote duration is separately configurable and generally shorter.
- Countdown is presentation only; server expiry is authoritative.
- Clock skew, delayed submission and duplicate requests are handled by server state and idempotency.
