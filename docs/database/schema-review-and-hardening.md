# Physical schema review and implementation constraints

Status: specification review. The SQL drafts are not migrations and must not be applied to a live database.

## Findings requiring resolution before migration authoring

### 1. Nullable columns in unique keys

MySQL permits multiple NULL values in a unique index. Therefore:
- `asset_networks(asset_id, network_code, token_identifier)` does not prevent duplicate native-asset rows where `token_identifier IS NULL`.
- `ledger_accounts` owner-scoped uniqueness (where owner identity is nullable) must not rely on a nullable owner column to enforce one platform account.

Required resolution:
- Store a canonical, non-null network asset identity (for example a normalized empty string for native assets) and include it in the unique key; enforce normalization in application and database constraints.
- Use a non-null canonical owner key / account scope for ledger uniqueness, or split platform and owner account constraints into separate tables/indexes. Do not assume nullable unique columns provide the desired invariant.

### 2. Ledger balancing

A row-level CHECK cannot enforce that a set of ledger entries balances as a group. The posting use case must:
1. Start an InnoDB transaction.
2. Lock the relevant ledger transaction/idempotency scope.
3. Insert the transaction in a pending state and all entries.
4. Sum debit and credit amounts per currency using exact decimal arithmetic.
5. Reject if any currency is unbalanced or if required account/currency constraints fail.
6. Mark the transaction posted only after validation, in the same DB transaction.
7. Commit atomically.

Application DB credentials must not permit bypassing the posting service in normal operation. Any administrative correction is a compensating ledger transaction, never an update/delete of posted entries. Consider a stored procedure or restricted posting role if deployment topology supports it.

### 3. Polymorphic sessions and audit actors

A `(principal_type, principal_id)` pair cannot have a conventional foreign key to both customer and admin tables. The application must validate the principal at session creation and lookup. For stronger referential integrity, consider a shared principals table with one-to-one customer/admin profile tables before finalizing migrations.

### 4. Financial numeric constraints

- Use DECIMAL columns with precision/scale selected per asset and currency; reject values that exceed configured precision.
- BCMath calculations operate on normalized decimal strings. Never cast financial values to float.
- Define rounding mode and scale for every conversion, fee, spread, and ledger posting.
- Ensure quote values are snapshots and cannot be recalculated from mutable pricing rules after acceptance.

### 5. External provider records

- Provider event identity must be unique per provider and event ID.
- Persist the raw-body hash, signature verification result, receipt timestamp, and processing state before acknowledging the webhook.
- Encrypt retained payloads where they contain personal or sensitive data; apply retention limits.
- Chain transfer uniqueness must reflect actual chain semantics. A string output index is acceptable as a normalized key only if the adapter canonicalizes it consistently.
- A transfer may be observed before it can be associated with a deposit intent; retain unmatched transfers for reconciliation rather than discarding them.

### 6. Financial lifecycle integrity

- Deposit intent creation and quote consumption must be atomic from the application's perspective. Provider address allocation is an external side effect and must use an outbox/resumable allocation state, not an unprotected call inside a DB transaction.
- A withdrawal reservation, approval/rejection, cancellation and payout reconciliation must each be guarded by locked state transitions and idempotency.
- Gift-card settlement must link a reviewed trade, accepted quote, media/review evidence, and one ledger posting.
- Every state transition records actor, reason, correlation ID, and timestamp.

### 7. Identity and privacy

- Customer and admin identities remain separate. OAuth identity tables link only to customers.
- Session tokens are stored as hashes; session lookup must bind the guard type.
- Sensitive gift-card codes/PINs and bank details must be encrypted or tokenized, masked in normal responses, and excluded from logs.
- Private media metadata must enforce ownership and purpose; storage keys are not public identifiers.

## Required schema hardening before migrations

- Add explicit foreign keys for every unambiguous relationship and document why polymorphic references cannot use one.
- Add CHECK constraints for positive amounts, valid ranges, and timestamp/state consistency where supported by the minimum MySQL version.
- Add indexes from actual query patterns: owner + created time, status + created time, expiry + state, provider reference, and queue assignment.
- Decide whether customer email is optional and how OAuth-only accounts with absent/unverified email are represented.
- Decide how currency precision and asset/network precision are versioned so historical records retain the precision used at posting time.
- Add migration rollback policy; financial data migrations may require forward-only compensating migrations rather than destructive rollback.
- Add seed data only for safe reference catalogues. Never seed production credentials or demo admin passwords.

## Release gate

Do not create executable migrations until these constraints are incorporated, the logical and physical schema are reconciled, and integration tests prove uniqueness, locking, idempotency, ledger balance, and append-only behavior.
