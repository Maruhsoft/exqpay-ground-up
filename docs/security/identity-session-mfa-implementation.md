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

## Operational requirements before enabling login

- Add request-level rate limits by identifier and IP, generic login errors, and enumeration-resistant response timing.
- Record login attempts and security events without storing passwords, TOTP codes, recovery plaintext, or secrets.
- Use Argon2id password hashes and password_needs_rehash on successful authentication.
- CSRF protection is mandatory for cookie-authenticated state changes.
- Add integration tests for session isolation, revocation, expiry, suspended accounts, permission denial, MFA enrollment, replay, recovery-code single use, and admin step-up.
- Migration runner must track applied migration names/checksums and apply each migration transactionally where MySQL DDL semantics permit. This migration is for the new v2 database only.
