# Financial state machines and invariants

This document defines canonical lifecycle states. API responses, admin queues, notifications, and database constraints must use these transitions rather than inventing independent status values.

## 1. Crypto deposit intent

States:
- `quote_pending`: quote is being calculated; not yet accepted.
- `awaiting_address`: accepted quote; address allocation requested.
- `awaiting_payment`: unique address assigned and presented.
- `detected`: matching transfer observed but not yet sufficiently confirmed.
- `confirming`: confirmation count is advancing.
- `confirmed`: provider/on-chain evidence meets finality policy.
- `settled`: balanced ledger posting completed.
- `expired_unpaid`: intent expired with no matching transfer.
- `late_payment`: transfer observed after expiry; requires policy-based exception handling.
- `partial_payment`: received amount below required tolerance.
- `overpayment`: received amount exceeds expected tolerance.
- `wrong_asset_or_network`: transfer cannot satisfy intent asset/network.
- `reorged`: previously observed confirmation was reversed by chain reorganization before settlement.
- `exception_review`: automated processing cannot safely classify or settle.
- `cancelled`: cancelled before a transfer is observed.

Allowed high-level transitions:
`quote_pending → awaiting_address → awaiting_payment → detected → confirming → confirmed → settled`.
Exception branches may transition to `exception_review`; only evidence-backed resolution can move them to settlement or a terminal non-credit state.

Invariants:
1. One intent has one immutable quote snapshot and one assigned address per provider-defined uniqueness policy.
2. Address allocation failure does not create a payable intent; retry uses the same idempotency key and provider request identity.
3. A transfer is matched by provider identity plus chain/network, asset/contract, address, and amount policy—not by customer-supplied hash alone.
4. Provider events are persisted before acknowledgement and deduplicated.
5. Confirmations are monotonic only within a stable chain view; reorg handling can reverse unposted observations.
6. Exactly one settlement posting per qualifying transfer/intent. Ledger posting and state transition commit atomically.
7. Never settle a late, partial, excess, wrong-network, or ambiguous transfer silently.
8. Expiry stops quote acceptance; it does not erase a subsequently observed real transfer.

## 2. Gift-card trade

States:
- `draft`: customer is preparing submission.
- `quoted`: valid rate lock exists.
- `submitted`: customer submitted e-code or physical card details/media.
- `queued`: eligible for operations review.
- `under_review`: reviewer has opened the case.
- `clarification_requested`: customer action required.
- `resubmitted`: customer supplied clarification/evidence; returns to queue.
- `approved`: reviewer accepted trade under locked quote or an explicitly accepted re-quote.
- `rejected`: terminal decision with reason.
- `settlement_pending`: approved value is being posted/paid.
- `settled`: customer ledger credit/payout completed.
- `cancelled`: cancelled before review/decision if policy permits.
- `expired`: quote expired before submission; submitted trades retain their accepted quote snapshot.

Invariants:
- Brand, issuing country, format, face currency, denomination, quote version, USD base value, fiat payout estimate, fee, and expiry are snapshotted.
- A submitted trade cannot be repriced silently. If manual review requires a different value, create a new quote and require customer acceptance before approval.
- E-code/PIN is encrypted with an application data key and never written to logs, analytics, audit payloads, or notifications. Reveal is permission-gated and audited.
- Physical media has explicit purpose labels (front, back, receipt, other), owner, checksum, detected MIME, scan state, and private access policy.
- Duplicate detection can flag same encrypted-secret fingerprint or media hash but cannot auto-reject without policy.
- Admin decision requires a reason and optimistic version/state check.
- Approval cannot credit twice; unique settlement reference and ledger idempotency enforce exact-once posting.

## 3. Withdrawal

States:
- `requested`: validated request created.
- `reserved`: available funds moved to a reserved ledger account.
- `pending_review`: awaiting admin decision.
- `approved`: payout permitted; instruction not yet submitted.
- `processing`: treasury/provider execution initiated.
- `paid`: payout evidence reconciled.
- `rejected`: rejected; reservation released.
- `cancelled`: customer cancellation accepted before processing; reservation released.
- `failed`: payout attempt failed; funds remain reserved until retry or release decision.
- `reversed`: previously paid payout was reversed with evidence and compensating ledger entries.
- `exception_review`: conflicting/unknown payout outcome.

Invariants:
- Only active, verified, whitelisted bank accounts can be selected.
- Bank account edits/deactivation after request creation do not mutate the immutable destination snapshot for that request; material changes require a new request or controlled cancellation.
- Request amount, fee, net amount, currency, destination snapshot, and pricing version are immutable.
- Funds are reserved atomically before review. Rejection/cancellation releases reserve exactly once.
- Payout instruction is idempotent. Unknown provider outcome is reconciled before retry to avoid double payment.
- For configured high-risk/high-value thresholds, maker and checker must be different admin principals.
- A paid state requires external payout evidence/reference and reconciliation; an admin click alone is not proof of payment.

## 4. Ledger posting model

Ledger transaction states: `pending`, `posted`, `reversed`. A pending transaction has no effect on available balance. Posted entries are immutable. Reversal creates a new balanced transaction referencing the original.

Every posted transaction must:
- contain at least two entries;
- use one currency per balanced group (multi-currency transactions use explicit FX/clearing accounts and balanced groups per currency);
- have positive amounts and debit/credit side;
- balance exactly using fixed-scale decimal arithmetic;
- have a unique business reference and idempotency scope;
- commit with the domain state transition in one DB transaction.

### Illustrative postings

| Event | Debit | Credit |
|---|---|---|
| Customer crypto sale settlement (fiat liability) | Treasury/clearing asset | Customer available fiat liability |
| Customer withdrawal reservation | Customer available liability | Customer reserved liability |
| Withdrawal rejection/cancel | Customer reserved liability | Customer available liability |
| Withdrawal paid | Customer reserved liability | Treasury/clearing asset |
| Gift-card trade approval | Gift-card inventory/expense or settlement clearing | Customer available fiat liability |
| Referral reward | Referral expense | Customer available fiat liability |
| Fee recognition | Customer payable / clearing as appropriate | Platform fee revenue |

Exact account classes and balancing directions must be validated against the accounting model and currency. Never force a debit/credit example into production without an accountant-reviewed chart of accounts.

## 5. Concurrency and idempotency
- Every mutation carries a high-entropy idempotency key.
- Store actor, operation, key, canonical request hash, processing status, response code/body reference, and expiry/retention.
- Same key + same hash returns the original result; same key + different hash returns 409.
- Lock rows in deterministic order to reduce deadlocks; retry deadlocks a bounded number of times.
- Unique constraints remain the final guard against duplicate provider events, ledger postings, settlement, and payout instructions.
- Use an outbox table for notifications and external side effects. Never send a payout or email from inside an open database transaction.
