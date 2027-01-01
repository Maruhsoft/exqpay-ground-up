# Customer Google OAuth implementation

## Authentication boundary

Customer sign-in uses Google OpenID Connect only at launch. The provider registry is customer-scoped and extensible. Administrator authentication remains local username/email plus password and mandatory TOTP MFA, with initial administrator creation through the trusted CLI provisioner. There are no administrator OAuth routes, provider identities or registry access.

## Implemented flow

1. The customer begins at `GET /api/v1/auth/customer/google/start`. The server creates random state, nonce and PKCE verifier and returns Google's authorization URL.
2. State and nonce are SHA-256 hashed in the database; the PKCE verifier is encrypted at rest. State expires and is atomically consumed once.
3. Google redirects to the configured `GOOGLE_OAUTH_REDIRECT_URI` callback. The server exchanges the code over a bounded HTTPS client with TLS verification and redirects disabled.
4. The ID token is verified using Google's JWKS and RS256. Issuer, audience/authorized party, expiry, issued-at, not-before, subject and the stored nonce hash are checked. Only verified email claims are accepted.
5. Identities are resolved by the unique `(provider, provider_subject)` pair. New customer and identity rows are created transactionally. An existing customer with the same email is never silently linked; the sign-in is rejected pending an authenticated account-linking flow.
6. A customer-only session and CSRF cookie are issued. The browser is redirected to the customer portal. Admin session tables and authentication services are not used by this flow.

## Security properties

- Authorization Code + PKCE S256, state and nonce.
- Fixed Google token/JWKS destinations, HTTPS-only, verified TLS, bounded timeouts and response size, no redirects.
- RS256 only; signature and OIDC claim validation.
- One-time, expiring state consumption; encrypted PKCE verifier; hashed state and nonce.
- No email-only account linking.
- Customer session issuance only; administrator authentication remains independent.
- Customer password-login API is disabled. Customer MFA management remains available after Google sign-in.

## Remaining release work

The code path is wired, but production readiness still requires a complete CI pass on the final branch head, MySQL integration coverage for state replay/concurrency and identity uniqueness, end-to-end browser tests against a configured Google OAuth client, and implementation of authenticated account linking with recent step-up MFA. Do not advertise sign-in as production-ready until these checks pass.
