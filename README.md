# Exqpay v2

A ground-up rebuild of Exqpay: a customer-facing crypto and gift-card trading platform with a separately governed administrative workspace.

## Project status

**Phase 0 — product and system specification.** Application code must not begin until the feature maps, user journeys, API contract, database model, security model, and customer–admin wiring matrix are reviewed as a coherent baseline.

## Product model

Customers sell supported crypto assets and gift cards to Exqpay and receive fiat payouts. NGN is the initial display and payout currency. USD is the internal calculation base. Exqpay operates its own fiat treasury; no exchange, Binance Pay, Bybit, or third-party off-ramp is part of this design.

Supported crypto assets: BTC, ETH, SOL, USDT. Fystack is the specified wallet infrastructure provider, subject to technical and commercial validation before production credentials or funds are used.

## Architecture principles

- Framework-free, modular PHP with explicit boundaries and dependency injection through small interfaces.
- Versioned JSON REST API under `/api/v1`.
- Shared frontend component system with isolated customer and admin shells and authorization gates.
- Append-only, double-entry financial ledger; balances are projections, never mutable source-of-truth fields.
- Decimal arithmetic using BCMath; no floating-point money calculations.
- Idempotent financial commands, transactional row locks, and auditable state transitions.
- Public pages rendered by a lightweight PHP engine from structured JSON content.
- Upload validation, storage abstraction, and media metadata from the beginning.
- Provider integrations behind adapters; external services must be replaceable and testable.

## Specification map

- [Specification baseline review](specifications/baseline-review.md)
- [Customer feature map](specifications/customer-feature-map.md)
- [Admin feature map](specifications/admin-feature-map.md)
- [Customer journeys](specifications/customer-journeys.md)
- [Admin journeys](specifications/admin-journeys.md)
- [Customer–admin wiring matrix](specifications/feature-wiring-matrix.md)
- [Versioned frontend feature registry](specifications/frontend-feature-registry.md)
- [API v1 route inventory](specifications/api-v1.md)
- [Detailed financial and identity API contracts](docs/api/endpoint-contracts.md)
- [Account and platform API contracts](docs/api/endpoint-contracts-platform.md)
- [Logical database schema](specifications/database-schema.md)
- [Physical schema draft](docs/database/physical-schema-draft.sql)
- [Supplemental schema draft](docs/database/physical-schema-supplement.sql)
- [Physical schema review and hardening requirements](docs/database/schema-review-and-hardening.md)
- [Architecture overview](docs/architecture/overview.md)
- [Application directory and dependency architecture](docs/architecture/application-directory-architecture.md)
- [Financial state machines](docs/architecture/financial-state-machines.md)
- [Pricing and quote engine](docs/architecture/pricing-and-quote-engine.md)
- [Fystack integration contract](docs/integrations/fystack-integration.md)
- [Legacy gift-card reference](docs/architecture/legacy-gift-card-reference.md)
- [Security baseline](docs/security/security-baseline.md)
- [Open decisions](docs/decisions/open-decisions.md)
- [ADR-0001: architecture baseline](docs/decisions/adr-0001-architecture-baseline.md)

## Application status

The initial PHP foundation is in place: Composer autoloading, a small HTTP request/response layer, exact-route dispatch, a versioned health endpoint, and starter unit tests. Feature modules are not implemented yet. Do not add production secrets to Git. Copy `.env.example` to `.env` for local development and keep `.env` untracked.

## Local setup

Requirements: PHP 8.1+, Composer, PDO, and the extensions required by the selected feature (BCMath is required before financial modules are enabled).

```sh
composer install
composer lint
composer test
php -S 127.0.0.1:8080 -t public
```

Health check: `GET /api/v1/health`.

## Non-goals

- Binance Pay, Bybit, exchange accounts, or external off-ramp integrations.
- Treating screenshots or customer-uploaded proof as evidence of an on-chain crypto deposit.
- Mutable balance fields as the authoritative financial record.
- Customer OAuth identities having any path to administrative authorization.
