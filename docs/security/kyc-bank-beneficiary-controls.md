# KYC and bank-beneficiary enforcement

This document records the implementation boundary for customer verification and fiat withdrawal destinations.

## KYC data lifecycle

Migration `0005_customer_kyc_lifecycle.sql` adds customer verification status and level, versioned submissions, private document metadata, and append-only review events. Identity document numbers are stored as ciphertext plus a keyed-safe fingerprint supplied by the application; raw document numbers must never be logged or returned in API responses.

Allowed customer states are:

- `not_started`: no submission yet.
- `pending`: awaiting compliance review.
- `action_required`: customer must provide requested information or replacement documents.
- `approved`: approved at the recorded KYC level.
- `rejected`: rejected with a recorded reason; any permitted resubmission is a new numbered submission.

The `KycEligibility` guard checks the active customer, approved state, and minimum configured level on the server. It is intended to be called inside every restricted command/service, not just in frontend route guards. The default policy requires standard KYC. A customer-facing page or API must not infer approval from document upload or submission.

## Document handling requirements

The schema stores private object keys and integrity metadata, not public URLs. The upload implementation must validate file bytes and detected MIME (not just extension), size, image dimensions, PDF structure, malware scanning policy, and document-kind requirements. Files must be stored outside the public web root with random object keys and authorization-checked, short-lived reads. Access and deletion must be audited. Retention follows the configured policy and applicable legal hold.

## Review controls

Compliance review must require an authenticated admin principal with explicit KYC permissions and fresh step-up MFA. Approve, reject, and request-information actions must use row locks and state-transition checks, write a review event and security audit event in the same transaction, and update the customer summary status atomically. A reviewer cannot approve their own submission where separation-of-duties policy applies.

## Bank beneficiary lifecycle

Migration `0006_customer_bank_whitelist.sql` adds customer-owned bank accounts, ownership verification status, explicit whitelist status, account event history, and a customer-bound withdrawal destination relation.

A bank destination is eligible only if all of the following hold at command time:

1. The bank account belongs to the authenticated customer.
2. The account is active.
3. Ownership verification is `verified`.
4. Whitelist status is `whitelisted`.
5. The bank account currency matches the withdrawal currency.

`BankAccountWhitelist::requireEligibleDestination()` enforces these checks in the backend and returns only masked account details. The caller must use this guard immediately before creating/reserving a withdrawal, within the same transaction boundary as the withdrawal command. Never accept arbitrary account number, bank name, or beneficiary name in a withdrawal request.

Ownership verification may be supplied by a verified provider lookup, micro-deposit flow, or controlled manual review. Until a provider is configured and verified, manual review is the safe default; do not mark an account verified merely because a customer entered a matching account name. Whitelist and block/revoke actions require authorized admin permission, mandatory reason, step-up MFA, and audit events. Editing sensitive beneficiary details must invalidate the prior verification and whitelist.

## Current implementation boundary

Implemented in this branch: schema migrations, data constraints/indexes, KYC eligibility guard, bank whitelist eligibility guard, and integration-test coverage for KYC gating and cross-customer/currency destination rejection.

Not yet implemented: customer KYC submission/document upload UI and API, admin KYC review UI and API, secure private file storage/scanning, bank account add/lookup/ownership verification journey, admin whitelist controls, and the withdrawal command/ledger integration that invokes both guards atomically. These features must not be represented as complete or exposed as enabled until their end-to-end tests pass.
