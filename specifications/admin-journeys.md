# Admin journeys

## A. Admin authentication
1. Admin opens isolated admin route and submits credentials.
2. Backend checks admin principal, password hash, throttling, device/session policy, and MFA.
3. Session is regenerated; role and permission set are loaded from server-side records.
4. Sensitive actions request step-up MFA where policy requires.

## B. Crypto deposit monitoring
1. Operations opens deposit queue and filters by asset, network, state, age, or provider reference.
2. Admin inspects intent, quote, assigned address, webhook events, polling observations, and confirmations.
3. Admin can request safe reconciliation; idempotency and event deduplication prevent duplicate state changes.
4. Exceptions are classified and assigned; any manual resolution requires a permitted action, evidence, reason, and audit record.
5. Admin cannot create a confirmed on-chain transfer without provider/on-chain evidence.

## C. Gift-card review
1. Reviewer opens oldest eligible trade.
2. Sensitive e-code is revealed only with permission and is masked by default; images are served through short-lived authorized access.
3. Reviewer compares submitted details to brand/region/format rules and current locked quote.
4. Reviewer approves, rejects, or requests clarification with mandatory reason.
5. State transition, reviewer, timestamp, and evidence references are audited.
6. Approval initiates the defined settlement/payout workflow; repeated decisions are rejected as conflicts.

## D. Withdrawal approval
1. Finance opens pending withdrawal.
2. System displays available/reserved ledger position, beneficiary verification, account whitelist state, risk flags, and limits.
3. Reviewer approves or rejects with reason; high-value actions may require dual control.
4. Approval creates one payout instruction with idempotency key; rejection releases reserve through ledger entries.
5. Payout outcome is reconciled against treasury/provider reference; exceptions remain visible.

## E. Currency/rate administration
1. Authorized admin adds or updates fiat currency metadata and payout availability.
2. Pricing admin changes source, spread, fee, rounding, or lock policy.
3. System validates precision, bounds, and margin safety; changes become effective according to policy.
4. Audit event captures actor, previous/new values, reason, and approval chain.
5. Cache invalidation and customer-facing effective timestamp are published.

## F. Customer and referral management
- Search customer and inspect allowed profile/security/transaction data.
- Suspend/reactivate with scoped reason and audit.
- Review referral attribution and suspected abuse; reward adjustments use ledger entries, never direct balance edits.

## G. Audit and configuration
- Auditor searches immutable events and exports permitted reports.
- Security admin revokes sessions, resets MFA under controlled recovery, and reviews login anomalies.
- Configuration changes are validated, secret values remain masked, and every mutation is audited.
