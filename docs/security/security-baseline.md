# Security baseline

## Trust boundaries
- Customer and admin are separate security principals with separate guards, sessions, permissions, and route namespaces.
- Never accept role, account status, amount, price, fee, network, or payout status from client as authoritative.
- OAuth authenticates customers only. Validate state, nonce, issuer, audience, signature, expiry, and exact redirect URI.

## Request filtering and abuse controls
Use layered controls rather than relying on a single regex WAF. Cover at minimum: SQL injection, XSS, CSRF, SSRF, path traversal, local file inclusion, command injection, header/response splitting, request smuggling, parameter pollution, mass assignment, unsafe deserialization, prototype/payload confusion at boundaries, MIME spoofing, magic-byte mismatch, oversized bodies, decompression bombs, brute force, credential stuffing, enumeration, session fixation, replay, open redirects, IDOR/BOLA, privilege escalation, race conditions, and webhook forgery.

- Parameterized PDO statements; allowlisted sort/filter fields.
- Context-aware output encoding; restrictive CSP; no unsafe inline script by default.
- CSRF tokens and SameSite cookies for cookie-authenticated mutations.
- SSRF controls: strict provider host allowlists, DNS/IP validation, block private/link-local/metadata ranges, disable redirects or revalidate every hop, bounded response sizes/timeouts.
- Uploads: extension allowlist, MIME sniffing and magic-byte validation, random storage keys, malware scanning where available, image re-encoding, private storage, authorization on retrieval.
- Rate limits by IP, account, route, and risk signals; progressive delays and lockout policy resistant to denial-of-service abuse.

## Authentication/session
- Argon2id password hashing for admins; MFA required for admins and customers per policy.
- Secure, HttpOnly, SameSite cookies; Secure in production.
- Rotate session ID on login and privilege change; idle and absolute expiry; revoke sessions on password/MFA/security events.
- Store MFA secrets encrypted; recovery codes hashed and single-use.
- Step-up MFA for payout approvals, bank changes, MFA reset, secret/config changes, and exceptional financial resolution.

## Financial integrity
- BCMath only for amounts/rates; reject exponent notation and invalid precision.
- InnoDB transactions and row locks; idempotency on all financial commands.
- Immutable double-entry ledger, per-currency balancing, compensating corrections.
- Quote snapshot captures exact rate, fee, spread, pricing version, and expiry.
- Margin checks before accepting a trade; rounding rules explicit and deterministic.
- No credit solely from untrusted client or webhook payload; provider evidence and reconciliation required.

## Audit and operations
- Append-only audit events for auth, session/IP changes, pricing, admin actions, payout, deposit exceptions, and configuration.
- Redact secrets, OAuth tokens, e-codes, full bank account numbers, and sensitive upload URLs.
- Correlation IDs across API, provider event, ledger posting, and notification.
- Backup/restore tests, key rotation, incident response, least privilege, and alerting are release requirements.
