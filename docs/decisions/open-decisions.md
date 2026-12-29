# Open decisions and validation gates

These items must be resolved or explicitly accepted as launch assumptions before implementation reaches the relevant module.

## Fystack integration
- Confirm supported chains/assets and exact USDT network variants.
- Confirm one-time address allocation semantics, address reuse policy, expiration, and whether addresses are unique per intent or per customer.
- Confirm webhook signature format, event IDs, retry behavior, delivery guarantees, confirmation fields, polling endpoints, rate limits, sandbox availability, and settlement finality.
- Confirm custody model, ownership of keys, withdrawal capabilities, compliance obligations, fees, limits, and service availability.
- Define late, partial, excess, wrong-network, and under-confirmed deposit handling.

## Fiat and payout
- Define initial NGN payout rail and beneficiary verification provider/process.
- Define treasury reconciliation, payout execution method, limits, cutoffs, reversals, and proof-of-payment requirements.
- Decide dual-control thresholds and whether any payout automation is enabled at launch.

## OAuth and MFA
- Select customer OAuth provider(s) and exact identity attributes.
- Select MFA methods (TOTP, passkeys, email/SMS fallback) and recovery policy.
- Confirm whether customer MFA is mandatory at registration or required before financial actions.

## Pricing and gift cards
- Select price-feed source(s), terms, supported pairs, rate limits, and stale-data behavior.
- Define USD-to-NGN conversion source and pricing cadence.
- Define asset-specific spread, fee, rounding, and minimum-margin policy.
- Define gift-card catalogue, valuation source, brands/regions, e-code handling, and review SLA.

## Product policy
- Define KYC/AML, sanctions screening, transaction limits, record retention, privacy notices, and jurisdictional requirements.
- Define customer dispute/appeal policy and support service levels.
- Define referral eligibility, reward timing, caps, and abuse policy.
- Confirm supported fiat currencies and which have payout rails.

## Technical operations
- Hosting/runtime PHP version and extensions (BCMath, PDO MySQL, OpenSSL, Sodium, GD/Imagick as applicable).
- Realtime transport availability; fallback polling intervals and backoff.
- Storage backend, malware scanning, backup, restore, and key management.
- Deployment topology, cron/scheduler, queue/worker mechanism, observability, and incident alerting.

## Release gates
No real funds or production provider credentials until provider contracts, security review, ledger tests, reconciliation tests, backup/restore, operational runbooks, and end-to-end acceptance tests pass.
