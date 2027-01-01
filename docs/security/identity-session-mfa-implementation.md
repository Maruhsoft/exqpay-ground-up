# Identity, session and MFA foundation

## Principal separation

- Customer identities exist only in customers and customer OAuth identities. Admin identities exist only in admins and use dedicated admin credentials.
- Customer and admin session records are stored in different tables, use different cookie names, and are resolved only by their matching guard.
- Admin cookies use SameSite=Strict; customer cookies use SameSite=Lax. Both are HttpOnly, Secure in production, host-only, and path=/.
- Customer OAuth is never an admin login mechanism. No client-provided role or account status is trusted.
- Route groups must bind to the corresponding guard; admin routes additionally require an explicit permission.
- Session tokens are random 256-bit opaque values. Only SHA-256 token hashes are stored. Rotate on authentication and privilege changes; revoke on logout, credential changes, MFA reset, suspension, and security incidents.
- Enforce idle and absolute expiry at the application policy layer. Re-check principal status on each authenticated request; a valid session alone does not imply an active account.

## Authorization

Permission codes are stable backend identifiers, e.g. customers.read, customers.suspend, deposits.review, withdrawals.approve, pricing.manage, security.mfa.recover. The UI may hide unavailable actions for clarity, but every API command independently checks permission. Roles are bundles of permissions, not hardcoded authorization conditions. Deny by default. Permission changes and role assignments require audit events and appropriate step-up MFA.

## MFA lifecycle

1. Begin enrollment: generate a cryptographically random TOTP secret and encrypt it before persistence.
2. Display a provisioning URI/QR once over an authenticated, no-store response. Pending enrollment is not yet an active factor.
3. Confirm enrollment with a valid TOTP. Persist the accepted time step to prevent replay.
4. Generate one-time recovery codes. Show plaintext once; persist only password hashes. Never log or return them again.
5. Login: verify password, then require MFA where policy says required. Do not issue a fully authenticated session before the MFA challenge succeeds.
6. Sensitive actions require recent step-up verification and record the verification timestamp.
7. Disable/replace MFA only after current factor or approved recovery proof, recent authentication, and an audit event. Admin MFA is mandatory.
8. Lost-device recovery is a separate, permission-gated, audited process. It must invalidate existing factors/recovery codes and revoke sessions. Never allow support staff to silently bypass MFA.

TOTP verification uses a narrow time window and rejects already accepted time steps. Recovery codes are single-use and compared using password verification. MFA secrets use authenticated encryption; key versioning and key rotation are required. The current SecretCipher is a low-level sodium secretbox primitive; production composition must source a dedicated key from the secret manager and persist key_version alongside ciphertext.

## Implemented application primitives

- `AuthenticationService` isolates customer email login from administrator username/email login, uses generic credential failures, records attempts, requires administrator MFA and issues no full session until a required MFA challenge is passed.
- HTTP routes are grouped under `/api/v1/auth/customer/*` and `/api/v1/auth/admin/*`; each has its own CSRF token, session cookie and login/MFA/logout path. Login uses JSON plus double-submit CSRF validation; session tokens are only delivered as HttpOnly cookies.
- `bin/provision-admin.php <username> <email>` creates the initial owner administrator with mandatory MFA already enabled. Apply migrations and the RBAC seed first; run it from a trusted server terminal and securely save the one-time authenticator secret and recovery codes.
- MFA login challenges are opaque, hashed at rest, expire after five minutes, and are consumed once. Completion rechecks account status and active MFA configuration.
- TOTP verification rejects replayed time steps. Recovery codes are password-hashed, individually consumed and only returned once at enrollment confirmation.
- `MfaService` supports pending enrollment, confirmation, recovery-code issuance and customer MFA disablement. Administrator MFA cannot be disabled through this service; customer sessions are revoked when MFA is disabled.
- `SessionStore` enforces principal status, absolute expiry, idle expiry and revocation using separate customer/admin tables.
- `StepUpGuard` checks the session's recent MFA timestamp for sensitive actions.
- `CsrfToken` provides cryptographically random synchronizer tokens and constant-time comparison.
- `MfaCipherFactory` expects `MFA_ENCRYPTION_KEY` as base64-encoded 32-byte key material. Generate a key with `php -r 'echo base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)), PHP_EOL;'` and store it in a secret manager, never in source control.

## Operational requirements before production use

- Tune and monitor the current database-backed login throttling by identifier/IP; add edge-level request throttling and alerting.
- Record login attempts and security events without storing passwords, TOTP codes, recovery plaintext, or secrets.
- Use Argon2id password hashes and password_needs_rehash on successful authentication.
- CSRF protection is mandatory for cookie-authenticated state changes; the current auth endpoints enforce double-submit CSRF tokens.
- Add integration tests for session isolation, revocation, expiry, suspended accounts, permission denial, MFA enrollment, replay, recovery-code single use, and admin step-up.
- Migration runner must track applied migration names/checksums and apply each migration transactionally where MySQL DDL semantics permit. This migration is for the new v2 database only.


## Authentication provider policy

Customer authentication is federated through Google OAuth only for the initial release. The implementation must use a provider-neutral OAuth/OIDC adapter and registry so additional providers can be introduced by configuration and a dedicated adapter without changing customer account, session, or journey logic. Google is the only enabled provider at launch; Apple is not enabled. Do not expose customer password login or customer password signup as an alternate authentication path.

Administrator authentication is deliberately outside the OAuth provider system. Administrators sign in with locally provisioned credentials and mandatory TOTP MFA. There is no administrator OAuth callback, provider mapping, public administrator signup, or self-service admin registration. The initial owner administrator is created once through the trusted CLI provisioner. Any later administrator account creation must be an authenticated, permission-checked administrative operation with audit history; it must not reuse customer OAuth.

## Administrator recovery-code rotation

An authenticated administrator can rotate recovery codes only by proving possession of the current TOTP factor. Rotation invalidates all previous recovery codes, stores only password hashes, and returns the new codes once. The operation is CSRF protected and writes a security event. It does not disable MFA or replace the authenticator factor.

Loss of the authenticator device is a separate break-glass recovery process. It must require documented identity verification, independent approval by another authorized owner/security administrator, immediate session revocation, factor replacement, notification, and immutable audit evidence. It must never be implemented as an unauthenticated reset link or an administrator self-service MFA bypass.
