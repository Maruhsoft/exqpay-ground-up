# Customer OAuth design

## Boundary

OAuth is a customer identity mechanism only. Administrator authentication remains local username/email plus password and mandatory TOTP MFA, with the initial administrator created through the one-time trusted CLI provisioning process. No administrator OAuth routes, provider identities, or provider registry are permitted.

## Provider extensibility

The customer OAuth registry accepts implementations of `OAuthProvider`. Google is the only provider enabled at launch. Adding another provider requires an explicit implementation and configuration; the registry does not automatically enable providers.

## Google OIDC flow

- The Google adapter uses the authorization-code flow, S256 PKCE, state, nonce, exact configured redirect URI and only openid/email/profile scopes.
- State and nonce are stored as SHA-256 hashes. The PKCE verifier is encrypted at rest and has a short, one-time lifetime.
- Callback state must be atomically consumed before code exchange.
- ID tokens must be verified against Google's current JWKS. The verifier must allow only RS256 and validate signature, issuer, audience, expiry, issued-at, nonce and subject.
- A verified email is required for first-time identity creation. Never link an OAuth identity to an existing account by email alone; linking requires an authenticated customer session and recent step-up proof.
- Resolve identities by the unique provider + subject pair. Create customer and provider link transactionally, then issue a customer-only session.
- Never log access tokens, ID tokens, authorization codes or secrets.

## Current implementation boundary

Implemented: customer-only provider contracts and registry, Google authorization URL construction with state/nonce/PKCE, token exchange adapter contract, encrypted one-time state persistence, and additive customer OAuth identity schema.

Still required before production: concrete hardened HTTP client, JWKS cache and cryptographic ID-token verifier, OAuth flow coordinator and callback controller, identity creation/account-linking use cases, customer session issuance integration, administrator lost-device recovery workflow, and browser acceptance tests. Google sign-in must not be advertised as functional until those pieces and their tests are complete.
