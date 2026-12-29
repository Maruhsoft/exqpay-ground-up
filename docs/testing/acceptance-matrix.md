# Acceptance and verification matrix

This matrix is the release evidence register. Each feature remains incomplete until its customer path, admin path, persistence, security and recovery behavior are tested together.

| Area | Customer acceptance | Admin acceptance | Integrity/security acceptance |
|---|---|---|---|
| Auth | OAuth and login, MFA, logout, recovery, sessions | Admin credential login, MFA, RBAC, session revocation | Customer OAuth cannot authenticate as admin; CSRF, fixation, enumeration and brute-force tests |
| Pricing | Ticker freshness, calculator, quote expiry and exact snapshot | Manage currencies, feeds, pricing versions and margins | BCMath-only arithmetic; stale feed fail-closed; no negative-margin rule accepted |
| Crypto deposit | Quote, unique address, QR, status timeline, refresh | Queue, provider event view, reconciliation, exception workflow | Signature/replay tests; duplicate webhook/poll; wrong network; partial/excess/late; reorg; exact-once ledger |
| Gift card | E-code and physical submission, multiple media, clarification, status | Catalogue/rates, review, reveal secret, approve/reject | Secret encryption/redaction; MIME spoofing; malicious image; duplicate submission; quote lock; exact-once settlement |
| Bank whitelist | Add, resolve/verify, mask, deactivate | Review exceptions and verification status | Customer cannot self-verify; ownership checks; bank edits re-verification; sensitive data encrypted |
| Withdrawal | Request, reserve, cancel eligible, view outcome | Review, approve/reject, payout submit/reconcile | Concurrent withdrawal race; maker-checker; unknown payout outcome; no duplicate external payment |
| Ledger | Read derived balances and transaction detail | Search/reconcile ledger | Every posted currency group balances; append-only; reversal entries; projection rebuild |
| Referral | Link attribution, eligibility, reward history | Rules, fraud review and reward controls | Self-referral and duplicate attribution prevention; reward only after qualifying finality |
| Media | Avatar and gift-card upload/preview | Authorized review access, platform media management | Random keys, signature sniffing, decode/re-encode, size/pixel limits, private access and cleanup |
| Support/notifications | Own case, replies, notifications, read state | Assign/respond/close and delivery visibility | Ownership, internal-note privacy, outbox retry and duplicate suppression |
| Audit | Own security activity and sessions | Search privileged events and export | Actor/reason/correlation captured; immutable log; secrets and PII redacted |

## Required automated test layers

1. **Unit:** decimal arithmetic, pricing, rounding, state transition policies, permission policies, quote expiry, idempotency key behavior.
2. **Repository/integration:** MySQL constraints, transaction rollback, row locks, unique event constraints, ledger balance checks, encryption, migrations.
3. **API contract:** schema validation, status codes, authorization, CSRF, ownership, rate limits, error envelopes and idempotency.
4. **Provider contract tests:** Fystack adapter using recorded synthetic fixtures and sandbox; signature, retries, pagination, timeout, duplicate, and malformed payloads.
5. **Browser E2E:** public, customer and admin journeys at mobile/tablet/desktop; role boundary and full financial lifecycle.
6. **Resilience:** process crash between provider call and DB commit, outbox retry, webhook replay, stale feed, provider outage, deadlock and concurrent requests.
7. **Security:** upload attack suite, SSRF allowlist tests, SQLi/XSS/CSRF, session fixation, IDOR/BOLA, privilege escalation and audit leakage.

## Financial release gates

- Ledger property tests prove total debits equal credits per currency for every posting type.
- Concurrent duplicate submissions result in one domain record and one posting.
- No test or production path can mutate posted ledger entries.
- A provider timeout with unknown outcome cannot trigger blind payout retry or duplicate deposit address assignment.
- Deposit settlement requires verified provider/on-chain evidence and configured finality.
- Withdrawal paid state requires reconciled payout evidence.
- Backup restore and ledger projection rebuild are demonstrated.
- All test funds, provider credentials and customer identities are synthetic until formal production readiness sign-off.
