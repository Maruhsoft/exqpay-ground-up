# API v1 contract (initial specification)

Base path: `/api/v1`. JSON request and response bodies. All endpoints require TLS in deployed environments.

## Response envelope

Success:
```json
{"success":true,"data":{},"meta":{"request_id":"..."}}
```

Failure:
```json
{"success":false,"error":{"code":"VALIDATION_ERROR","message":"Request could not be processed.","fields":{}},"meta":{"request_id":"..."}}
```

Errors must not disclose stack traces, SQL, secrets, internal paths, or provider credentials. Use correct HTTP status codes: 400 malformed request, 401 unauthenticated, 403 unauthorized, 404 missing/hidden resource, 409 state/idempotency conflict, 422 validation/business-rule failure, 429 throttled, 500 unexpected internal error, 502/503 provider availability as appropriate.

## Cross-cutting request rules
- JSON content type; strict request size and schema validation.
- Authenticated mutation requests require CSRF protection when cookie-authenticated.
- Financial POST operations require an idempotency key; key is scoped to actor and operation and stored with request hash/result.
- Pagination uses bounded `limit` and opaque cursor; filters are allowlisted.
- Amounts are decimal strings, never JSON floating-point numbers.
- Every response includes a request/correlation ID.
- Customer endpoints enforce ownership at query and service layers; admin endpoints enforce explicit permissions.

## Public
- `GET /public/config`
- `GET /public/content/{slug}`
- `GET /public/currencies`
- `GET /public/market/ticker`
- `POST /public/quotes/preview`

## Authentication
- `POST /auth/customer/oauth`
- `POST /auth/customer/logout`
- `POST /auth/customer/mfa/enroll`
- `POST /auth/customer/mfa/verify`
- `POST /auth/admin/login`
- `POST /auth/admin/mfa/verify`
- `POST /auth/admin/logout`

## Customer API
- `GET|PATCH /customer/profile`
- `POST /customer/profile/avatar`
- `GET|PATCH /customer/preferences`
- `GET /customer/sessions`; `DELETE /customer/sessions/{id}`
- `GET /customer/security/events`
- `POST /customer/mfa/enroll`; `POST /customer/mfa/verify-enrollment`; `POST /customer/mfa/disable`
- `GET /customer/balances`
- `GET /customer/transactions`; `GET /customer/transactions/{id}`
- `POST /customer/deposits/quotes`
- `POST /customer/deposits`
- `GET /customer/deposits`; `GET /customer/deposits/{id}`
- `POST /customer/gift-card-quotes`
- `GET /customer/gift-card-catalogue`
- `POST /customer/gift-card-trades`
- `POST /customer/gift-card-trades/{id}/media`
- `POST /customer/gift-card-trades/{id}/clarifications`
- `GET /customer/gift-card-trades`; `GET /customer/gift-card-trades/{id}`
- `GET|POST /customer/bank-accounts`
- `POST /customer/bank-accounts/{id}/verify`
- `DELETE /customer/bank-accounts/{id}`
- `POST /customer/withdrawals`
- `GET /customer/withdrawals`; `GET /customer/withdrawals/{id}`
- `POST /customer/withdrawals/{id}/cancel`
- `GET /customer/referrals`
- `GET /customer/notifications`; `POST /customer/notifications/{id}/read`; `POST /customer/notifications/read-all`
- `POST /customer/media`; `GET /customer/media/{id}`
- `GET|POST /customer/support-cases`
- `POST /customer/support-cases/{id}/messages`

## Admin API
- `GET /admin/profile`
- `GET /admin/sessions`; `DELETE /admin/sessions/{id}`
- `GET /admin/security/events`; `POST /admin/admins/{id}/mfa/reset`
- `GET /admin/dashboard`
- `GET /admin/customers`; `GET /admin/customers/{id}`; `PATCH /admin/customers/{id}/status`
- `GET|POST|PATCH /admin/currencies`
- `GET|POST|PATCH /admin/pricing/rules`; `POST /admin/pricing/rules/{id}/activate`
- `GET /admin/market-sources`; `PATCH /admin/market-sources/{id}`; `POST /admin/market-sources/{id}/refresh`
- `GET /admin/provider-health`
- `GET /admin/deposits`; `GET /admin/deposits/{id}`; `POST /admin/deposits/{id}/reconcile`; `POST /admin/deposits/{id}/resolve-exception`
- `GET|POST|PATCH /admin/gift-card-catalogue`
- `GET /admin/gift-card-trades`; `GET /admin/gift-card-trades/{id}`; `POST /admin/gift-card-trades/{id}/approve`; `POST /admin/gift-card-trades/{id}/reject`; `POST /admin/gift-card-trades/{id}/clarification`
- `GET /admin/bank-accounts`
- `GET /admin/gift-card-catalogue`; `POST /admin/gift-card-trades/{id}/secret-reveal`
- `GET /admin/withdrawals`; `GET /admin/withdrawals/{id}`; `POST /admin/withdrawals/{id}/approve`; `POST /admin/withdrawals/{id}/reject`; `POST /admin/withdrawals/{id}/reconcile`
- `GET /admin/ledger/entries`; `GET /admin/ledger/reconciliation`
- `GET|POST|PATCH /admin/referral-rules`; `POST /admin/referral-rules/{id}/activate`
- `GET /admin/referrals/abuse-cases`; `POST /admin/referrals/abuse-cases/{id}/resolve`
- `GET|POST|PATCH /admin/content`; `POST /admin/content/{id}/publish`
- `GET /admin/notifications/templates`; `POST /admin/notifications/templates`; `PATCH /admin/notifications/templates/{id}`; `POST /admin/notifications/templates/{id}/publish`
- `GET /admin/notifications/deliveries`; `POST /admin/notifications/deliveries/{id}/retry`
- `GET /admin/media`; `POST /admin/media`; `PATCH /admin/media/{id}`
- `GET /admin/support-cases`; `POST /admin/support-cases/{id}/assign`
- `GET /admin/audit-events`
- `GET|POST|PATCH /admin/media`
- `GET /admin/support-cases`; `POST /admin/support-cases/{id}/messages`; `POST /admin/support-cases/{id}/close`

## Webhooks and internal callbacks
- `POST /webhooks/v1/fystack`: signature verification, timestamp tolerance, raw-body validation, replay protection, durable inbox, deduplication, asynchronous processing. Never trust an event solely because its JSON claims a provider identity.

## Contract detail required before implementation
For every endpoint, document method, path, auth guard, permission, request schema, response schema, status codes, idempotency, rate limit, state transition, side effects, and audit event. This file is the route inventory, not the final OpenAPI-equivalent contract.
