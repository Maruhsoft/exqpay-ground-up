# API v1 endpoint contracts — account, operations and platform workflows

This document supplements `docs/api/endpoint-contracts.md`. Paths are relative to `/api/v1`. These contracts define minimum behavior; final DTO field names must be captured in OpenAPI before implementation. All responses use the common success/error envelope and request ID defined in `specifications/api-v1.md`.

## 1. Customer profile and sessions

### GET /customer/profile
Customer session. Returns the authenticated customer's public ID, display name, masked email/phone, verification flags, avatar media reference, preferred fiat/locale, account status and created date. Never returns OAuth tokens, internal numeric IDs, or secret fields.

### PATCH /customer/profile
Customer session + CSRF. Allowlisted fields only: display name, phone (if policy permits), preferred fiat and locale. Identity changes that affect verification require a separate challenge. Reject status, role, verification, balance and referral fields as mass assignment.

### POST /customer/profile/avatar
Customer session + CSRF; multipart media upload. Validates image dimensions, MIME and magic bytes, re-encodes raster images, stores under a random private/public media key according to avatar policy, and updates profile reference atomically. Returns media ID and safe rendition URLs.

### GET /customer/sessions
Returns own active/recent sessions with coarse device label, masked IP, created/last-seen/expiry timestamps and current-session marker.

### DELETE /customer/sessions/{id}
Revokes an owned session. A customer cannot revoke another principal's session. Revoking the current session terminates it after response.

## 2. Customer preferences and security

### GET /customer/preferences
Returns customer-controlled display preferences only: fiat display currency, locale, timezone and notification preferences. Does not change the account's payout currency or server-side eligibility.

### PATCH /customer/preferences
Customer session + CSRF. Allowlisted preference fields; no role, verification, security or financial fields.

### GET /customer/security/events
Returns a paginated, customer-safe subset of own sign-in, MFA, session and security events. Sensitive IP/device data is masked according to retention policy.

### POST /customer/mfa/enroll
Creates a short-lived enrollment challenge and returns the secret only once over the authenticated TLS session. The secret is not stored in plaintext and enrollment is not active until verified.

### POST /customer/mfa/verify-enrollment
Verifies the challenge and activates MFA. Rate-limited and single-use.

### POST /customer/mfa/disable
Requires recent MFA step-up and a purpose-bound challenge. Recovery-code use and disablement are audited.

## 3. Admin profile, sessions and security

### GET /admin/profile
Admin session. Returns own admin identity, assigned roles/permissions and MFA status. Permissions are informational to the UI; each endpoint rechecks them.

### GET /admin/sessions
Permission: `security.sessions.read`. Returns session metadata with secrets and raw token values excluded.

### DELETE /admin/sessions/{id}
Permission: `security.sessions.revoke`, step-up MFA for other privileged administrators. Revocation is audited; cannot revoke the last active break-glass path without policy approval.

### GET /admin/security/events
Permission: `security.audit.read`. Filtered security events with bounded pagination and redaction.

### POST /admin/admins/{id}/mfa/reset
Permission: `admins.mfa.reset`, step-up MFA, mandatory reason and dual-control policy. Invalidates sessions and recovery codes; sends a security notification through the outbox.

## 4. Pricing, currencies and market data administration

### GET /admin/pricing/rules
Permission: `pricing.read`. Returns paginated rules, dimensions, version, effective window and status. Secrets and raw provider credentials are never returned.

### POST /admin/pricing/rules
Permission: `pricing.create`. Creates a draft version. Validates supported dimensions, currency/asset precision, fee bounds, spread and minimum-margin policy. Does not silently activate the rule.

### PATCH /admin/pricing/rules/{id}
Permission: `pricing.update`. Draft-only edits. Active rules are immutable; changes create a new version.

### POST /admin/pricing/rules/{id}/activate
Permission: `pricing.activate`, step-up MFA where configured. Requires expected version, effective time and reason. Prevents overlapping active rules for the same dimensions unless explicit priority is defined.

### GET /admin/market-sources
Permission: `market_data.read`. Returns configured source identifiers, enabled state, health, freshness and last error category. No credentials.

### PATCH /admin/market-sources/{id}
Permission: `market_data.configure`. Updates allowlisted non-secret settings and enabled state. Secret rotation uses a separate secret-management operation; values are write-only and never echoed.

### POST /admin/market-sources/{id}/refresh
Permission: `market_data.refresh`. Enqueues an idempotent refresh and returns job status. Does not block the request on an upstream API call.

### GET /admin/currencies
Permission: `currencies.read`. Returns supported currency metadata and payout enablement.

### POST /admin/currencies
Permission: `currencies.create`. Adds a supported currency with validated ISO code, precision, locale and display symbol. New payout currencies remain disabled until treasury and payout readiness checks pass.

### PATCH /admin/currencies/{code}
Permission: `currencies.update`. Updates display metadata and enablement. Historical quotes/ledger entries retain original currency and precision snapshots. Disabling a currency does not delete historical records.

## 5. Gift-card catalogue and review administration

### GET /admin/gift-card-catalogue
Permission: `gift_cards.catalogue.read`. Returns brands, regions, formats, denominations and activation status.

### POST /admin/gift-card-catalogue
Permission: `gift_cards.catalogue.create`. Creates a catalogue item with validated brand/region/format constraints.

### PATCH /admin/gift-card-catalogue/{id}
Permission: `gift_cards.catalogue.update`. Versioned update; disabling an item prevents new quotes but does not invalidate accepted submissions without an explicit policy.

### GET /admin/gift-card-trades
Permission: `gift_cards.read`. Filter by state, brand, format, customer, assigned reviewer and date; cursor pagination.

### POST /admin/gift-card-trades/{id}/secret-reveal
Permission: `gift_cards.secret.reveal`, step-up MFA and mandatory reason. Reveal is time-limited, no-store, fully audited, and excluded from analytics/logs. This operation is not included in normal trade detail responses.

## 6. Referral operations

### GET /customer/referrals
Customer session. Returns own referral code/link, attribution summary, qualifying activity and reward states. Does not disclose referred users' private profile or transaction details.

### GET /admin/referral-rules
Permission: `referrals.rules.read`. Returns rule versions, eligibility, reward type, caps and active windows.

### POST /admin/referral-rules
Permission: `referrals.rules.create`. Creates a draft rule with explicit qualifying event, attribution window, abuse constraints, reward cap and currency.

### PATCH /admin/referral-rules/{id}
Permission: `referrals.rules.update`. Draft-only update; active versions are immutable.

### POST /admin/referral-rules/{id}/activate
Permission: `referrals.rules.activate`. Requires expected version, reason and effective time. Referral rewards are posted only after the qualifying financial event is finalized.

### GET /admin/referrals/abuse-cases
Permission: `referrals.abuse.read`. Returns risk signals and linked opaque IDs; does not expose unrelated private data.

### POST /admin/referrals/abuse-cases/{id}/resolve
Permission: `referrals.abuse.resolve`. Requires reason and outcome. Any reward reversal is a compensating ledger posting, not a mutable balance edit.

## 7. Notifications

### GET /customer/notifications
Customer session. Cursor-paginated own notifications with type, safe summary, read state and created time.

### POST /customer/notifications/{id}/read
Customer session + CSRF. Marks only an owned notification as read; idempotent.

### POST /customer/notifications/read-all
Customer session + CSRF. Marks current customer's notifications read; bounded operation.

### GET /admin/notifications/templates
Permission: `notifications.templates.read`. Returns template identifiers, channel, locale, revision and status.

### POST /admin/notifications/templates
Permission: `notifications.templates.create`. Creates draft template. Template variables are allowlisted and rendered with context-aware escaping.

### PATCH /admin/notifications/templates/{id}
Permission: `notifications.templates.update`. Draft-only edits with revision history.

### POST /admin/notifications/templates/{id}/publish
Permission: `notifications.templates.publish`. Validates required variables and preview policy before publishing.

### GET /admin/notifications/deliveries
Permission: `notifications.deliveries.read`. Filtered delivery status and retry metadata; recipient addresses and content are masked/redacted by default.

### POST /admin/notifications/deliveries/{id}/retry
Permission: `notifications.deliveries.retry`. Enqueues safe retry with deduplication. Does not duplicate financial side effects.

## 8. Support

### GET /customer/support-cases
Customer session. Lists only own cases and safe message previews.

### POST /customer/support-cases
Customer session + CSRF. Creates a case with bounded subject, category, description and optional owned media IDs. Applies abuse throttles and returns case ID/state.

### GET /customer/support-cases/{id}
Customer session. Returns only an owned case, its messages and safe attachment metadata.

### POST /customer/support-cases/{id}/messages
Customer session + CSRF. Adds a message only while case state allows customer response. Media IDs must be owned and eligible.

### GET /admin/support-cases
Permission: `support.read`. Filter by status, priority, category, assigned admin and age.

### POST /admin/support-cases/{id}/assign
Permission: `support.assign`. Assigns to an active admin; records previous/new assignee and reason.

### POST /admin/support-cases/{id}/messages
Permission: `support.reply`. Adds an admin message and schedules notification through the outbox.

### POST /admin/support-cases/{id}/close
Permission: `support.close`. Requires resolution category and summary. Reopening is a separate audited transition.

## 9. Media and content

### POST /customer/media
Customer session + CSRF; multipart upload. Creates a private staged media record bound to customer and permitted purpose. Enforces quota, dimensions, MIME/magic-byte agreement, malware scanning where available, random object key and retention expiry.

### GET /customer/media/{id}
Customer session. Serves or redirects to a short-lived authorized rendition only when the customer owns the media or is authorized through a linked trade/case.

### GET /admin/media
Permission: `media.read`. Lists media metadata with visibility, purpose, owner reference, scan state and lifecycle state. Does not expose storage keys.

### POST /admin/media
Permission: `media.create`. Creates a staged admin-owned media item.

### PATCH /admin/media/{id}
Permission: `media.update`. Updates metadata and visibility through an audited transition. Changing private media to public requires explicit authorization and validation.

### GET /admin/content
Permission: `content.read`. Lists page slugs, revisions, locale, publication state and updated time.

### POST /admin/content
Permission: `content.create`. Creates a draft content revision from schema-validated structured JSON. Arbitrary executable HTML/PHP/JavaScript and unsafe URL schemes are rejected.

### PATCH /admin/content/{id}
Permission: `content.update`. Updates a draft revision only; published revisions remain immutable.

### POST /admin/content/{id}/publish
Permission: `content.publish`. Publishes a validated revision and invalidates the public content cache.

### GET /public/content/{slug}
Public. Returns only the current published safe projection for the requested slug and locale. Drafts and admin-only metadata are never exposed.

## 10. Audit and dashboard

### GET /admin/dashboard
Permission: `dashboard.read`. Returns role/permission-filtered operational counts and aggregate metrics. It must not leak customer details to an admin lacking the relevant domain permission.

### GET /admin/audit-events
Permission: `audit.read`. Cursor-paginated immutable audit events with allowlisted filters and redacted before/after values.

### GET /admin/provider-health
Permission: `providers.health.read`. Returns provider adapter state, last successful check, latency and error category. No secret values or unrestricted raw payloads.

## 11. Contract and implementation rules

- Every mutation defines idempotency scope, request schema, response schema, state transition, audit event and rate limit in the final OpenAPI document.
- Upload routes define maximum size, accepted formats, purpose, retention, scan state and authorization for retrieval.
- Admin routes require a named permission in addition to the admin guard; the permission list above is the minimum contract.
- A UI-hidden route remains protected. No route infers permission from registry presence.
- Read endpoints use bounded cursor pagination and allowlisted filters.
- Financial commands preserve the transaction, locking, ledger and outbox rules in the financial endpoint contract.
- This document is a contract baseline, not an assertion that all listed endpoints are implemented.
