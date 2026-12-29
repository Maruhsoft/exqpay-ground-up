# Application directory architecture

## Goals

Keep the application framework-free and modular while allowing features to be implemented independently. The directory layout separates HTTP concerns, use cases, domain rules, infrastructure adapters, and role-specific presentation. It is a dependency contract, not a requirement to create empty folders before they are used.

## Target layout

```text
/
├── app/
│   ├── Bootstrap/
│   ├── Http/
│   │   ├── Middleware/
│   │   ├── Routing/
│   │   ├── Request.php
│   │   └── Response.php
│   ├── Auth/
│   │   ├── Customer/
│   │   └── Admin/
│   ├── Domain/
│   │   ├── Shared/
│   │   ├── Identity/
│   │   ├── Pricing/
│   │   ├── Deposits/
│   │   ├── GiftCards/
│   │   ├── Withdrawals/
│   │   ├── Ledger/
│   │   ├── Referrals/
│   │   └── Support/
│   ├── Application/
│   │   ├── Contracts/
│   │   ├── Shared/
│   │   └── [Feature]/
│   ├── Infrastructure/
│   │   ├── Persistence/Pdo/
│   │   ├── Providers/Fystack/
│   │   ├── MarketData/
│   │   ├── OAuth/
│   │   ├── Media/
│   │   ├── Notifications/
│   │   └── Observability/
│   ├── Policies/
│   └── Support/
├── bootstrap/
│   ├── app.php
│   └── container.php
├── config/
├── database/
│   ├── migrations/
│   └── seeds/
├── public/
│   ├── index.php
│   ├── api/v1/
│   ├── assets/
│   └── uploads/                 # only if explicitly public and web-served
├── resources/
│   ├── shared/
│   │   ├── components/
│   │   ├── styles/
│   │   └── registry/v1/
│   ├── customer/
│   │   ├── views/
│   │   └── shell/
│   ├── admin/
│   │   ├── views/
│   │   └── shell/
│   └── public/
│       ├── pages/
│       └── content/
├── routes/
│   └── api/v1/
│       ├── public.php
│       ├── customer.php
│       ├── admin.php
│       └── webhooks.php
├── storage/
│   ├── private-media/
│   ├── cache/
│   ├── logs/
│   └── outbox/
├── tests/
│   ├── Unit/
│   ├── Integration/
│   ├── Contract/
│   ├── Security/
│   └── Acceptance/
├── docs/
├── .env.example
├── .gitignore
└── composer.json
```

## Dependency direction

Allowed dependency flow:

```text
HTTP / Presentation
        ↓
Application use cases
        ↓
Domain model and domain services
        ↑
Infrastructure adapters implement application/domain ports
        ↑
Bootstrap composes concrete adapters
```

- Domain code must not import PDO, HTTP request/response classes, provider SDKs, filesystem paths, or frontend modules.
- Application use cases depend on interfaces (ports), not concrete adapters.
- Infrastructure implements ports and translates external formats into internal DTOs.
- Controllers are thin: validate transport input, resolve principal, authorize, call one use case, serialize output.
- Bootstrap is the composition root. No service locator calls from domain entities or domain services.
- Feature modules own their use cases, DTOs, policies, repositories' interfaces and tests. Cross-feature calls use explicit application contracts.

## PHP conventions

- Framework-free PHP 8.2+ baseline; confirm exact hosting PHP version before selecting syntax that exceeds it.
- PSR-4 autoloading through Composer; no full-stack framework.
- Strict types for new PHP files; namespaces follow `Exqpay\\...`.
- PDO prepared statements; repositories receive PDO through constructor injection.
- UTC timestamps at persistence boundaries; convert only for display.
- Decimal amounts and rates remain strings and use BCMath. Domain methods reject floats.
- Use immutable value objects for money, currency, quote identity, and state transitions.
- Avoid static global state. Inject clock, ID generator, logger, configuration, and external clients.

## HTTP and routing

- `public/index.php` is the sole front controller for application HTTP requests.
- Route definitions are split into public, customer, admin, and webhook files.
- Customer and admin routes bind to separate authentication guards and session cookies/scopes.
- API version is explicit in the route tree. Breaking contract changes require a new version.
- Webhook routes bypass browser CSRF only because they use provider signature verification, replay protection, and durable inbox processing.
- No route may rely on frontend registry visibility as authorization.

## Frontend separation

- Shared design tokens and low-level components live under `resources/shared`.
- Customer and admin shells have separate navigation, route resolution, stores, and API clients.
- Shared components must not import role-specific views or access privileged data.
- Feature views import their feature's registry identifiers, not hardcoded endpoint strings.
- Admin-only configuration and financial controls must never be included in customer bootstrap payloads.
- Public pages use structured JSON content and allowlisted components; content editors cannot inject arbitrary executable PHP or JavaScript.

## Public page renderer

The public renderer resolves a route to an allowlisted page template and a validated content document. JSON may provide text, media IDs, section types, and safe link destinations. It cannot choose PHP filenames, include paths, scripts, arbitrary HTML, or executable expressions. Cache published content projections and invalidate them on publish.

## Media and storage

- Private media is stored outside the document root and served through an authorization controller or short-lived signed URL.
- Public media uses opaque generated keys and an explicit public visibility flag.
- Original filenames are metadata only and never become storage paths.
- Temporary upload staging is private, quota-limited, and cleaned by scheduled maintenance.
- Storage adapter interface supports local private storage initially and object storage later without domain changes.

## Background work

Use a database-backed outbox and worker entry point for provider polling, webhook processing, notification delivery, quote expiry, feed refresh, and cleanup. Jobs must be idempotent, bounded, retryable, observable, and safe after process interruption. Cron is the initial scheduler; do not require a continuously running daemon on shared hosting.

## Configuration and secrets

- `.env` is loaded once during bootstrap and never committed.
- `.env.example` contains names and safe placeholders only.
- Configuration is validated at startup; missing required production secrets fail closed.
- Keep separate secrets and cookie names for customer and admin sessions.
- Never expose environment values in logs, diagnostics, or public config endpoints.

## Test placement

- Unit: domain calculations, state transitions, policies.
- Integration: PDO repositories, transactions, locking, migrations, adapters.
- Contract: route schemas, response envelopes, registry parity.
- Security: auth isolation, IDOR, CSRF, webhook replay, upload abuse, SSRF.
- Acceptance: full customer/admin journeys and financial invariants.
