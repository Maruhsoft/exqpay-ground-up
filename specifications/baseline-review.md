# Specification baseline review

## Review outcome

The initial product and architecture baseline is now documented across customer/admin feature maps, journeys, wiring matrix, API route inventory and endpoint contracts, logical/physical database drafts, security baseline, architecture, frontend registry, and acceptance matrix.

This is a specification baseline, not an implementation-complete or production-ready system. The documents describe intended behavior and verification requirements; they do not imply that external providers or operational policies have been validated.

## Coverage gates

| Area | Baseline status | Required before implementation of the module |
|---|---|---|
| Customer and admin feature coverage | Documented | Resolve any newly discovered journey gaps during contract tests |
| Customer/admin lifecycle journeys | Documented | Convert each journey to executable acceptance tests |
| Feature-to-endpoint wiring | Documented | Enforce registry/route parity and role projection tests |
| API v1 route inventory | Documented and reconciled with platform contracts | Publish final OpenAPI schemas and exact status/error matrices |
| Financial API contracts | Documented | Finalize DTO schemas, idempotency behavior and state conflict matrix |
| Platform API contracts | Documented | Finalize DTO schemas, pagination, limits and response examples |
| Logical/physical database | Drafted | Resolve schema review findings and produce ordered migrations |
| Security baseline | Documented | Threat model, deployment controls and security test suite |
| Application architecture | Documented | Confirm hosting runtime and extension availability |
| Acceptance matrix | Documented | Implement tests alongside each feature |
| Fystack | Adapter contract documented; provider not verified | Validate provider documentation, commercial terms, network support, sandbox and address semantics |
| Fiat payout | Product flow documented | Confirm initial NGN rail, treasury process, reconciliation and beneficiary verification |
| OAuth/MFA | Boundaries documented | Select OAuth provider and MFA/recovery policy |
| Market data/pricing | Calculation model documented | Select sources, pairs, refresh limits, spreads, fees and rounding policy |
| Gift-card catalogue | Flow documented | Approve launch brands, regions, valuation policy and review operations |
| Compliance and operations | Requirements identified | Confirm KYC/AML, sanctions, limits, retention, privacy, incident and dispute policies |

## Non-negotiable invariants

1. Customer and admin principals, sessions, route guards and frontend shells are isolated.
2. Customer OAuth never authenticates or elevates an admin.
3. Financial amounts use decimal strings and BCMath; no float arithmetic.
4. Posted ledger entries are immutable and balanced per currency.
5. Financial commands are idempotent and use transactional row locks.
6. External side effects are driven through durable outbox/inbox patterns.
7. Crypto credit requires verified provider/on-chain evidence and reconciliation.
8. Gift-card secrets and private media are protected and audited.
9. Withdrawals reserve funds atomically and require verified whitelisted beneficiaries.
10. Admin financial decisions are permissioned, reasoned and audited; sensitive actions use step-up MFA and dual control where policy requires.
11. Customer-visible status changes are refreshed automatically through events where available and bounded polling fallback.
12. Registry visibility is never treated as authorization.

## Implementation sequencing

Implementation may now proceed in vertical slices, but a slice must not bypass its unresolved external or policy gate. Start with repository/bootstrap, HTTP and security primitives, database connection/migrations, test harness, and customer/admin authentication separation. Then implement the shared quote/pricing foundation and complete one financial journey at a time.

The first financial slice is crypto deposits, with Fystack behind a mockable adapter in tests. Production address allocation and real-fund settlement remain disabled until the provider capability and contract checks are complete. Do not substitute invented provider endpoints or fabricated addresses.

## Change control

- Keep this document and the linked specifications synchronized when contracts change.
- Every implementation feature must link to its customer/admin journey, API contract, schema records, permissions, audit events and acceptance tests.
- Schema SQL under `docs/database` remains a draft. Only reviewed migration files under `database/migrations` may be executed.
- Never use legacy Exqpay production data or mutate the legacy repository as part of v2 development.
