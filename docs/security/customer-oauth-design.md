# Customer OAuth design

## Boundary

OAuth is a customer identity mechanism only. Administrator authentication remains local username/email plus password and mandatory MFA, with the initial administrator created through the one-time trusted CLI provisioning process. No administrator OAuth routes, provider identities, or provider registry are permitted.

## Provider extensibility

The customer OAuth registry accepts implementations of `OAuthProvider`. Google is the only provider enabled at launch. Adding another provider requires an explicit configuration and implementation; the registry does not automatically enable providers.

## Required Google OIDC flow

1. Generate cryptographically random state, nonce, and PKCE verifier.
2. Persist only SHA-256 hashes of state and nonce; retain the PKCE verifier with a short expiry and one-time consumption.
3. Redirect to Google's authorization endpoint with S256 PKCE, nonce, state, exact configured redirect URI, and only openid/email/profile scopes.
4. On callback, atomically consume state before exchanging the authorization code.
5. Exchange the code using the original verifier and exact redirect URI.
6. Verify the ID token signature against Google's current JWKS, allow only RS256, and validate issuer, audience, expiry, issued-at, nonce, and subject.
7. Require a verified email for first-time identity creation. Never link an OAuth identity to an existing account by email alone; linking requires an authenticated customer session and recent step-up proof.
8. Resolve identities by the unique provider + subject pair. Create customer identity and provider link transactionally, then issue a customer-only session.
9. Log security events without storing access tokens, ID tokens, authorization codes, or secrets.

## Current implementation boundary

The provider contracts, provider registry, one-time state persistence, and additive identity schema are established. The concrete Google network adapter, cryptographic JWKS/ID-token verifier, callback controller, authenticated account-linking use case, and browser acceptance tests remain to be implemented before the sign-in button can be considered functional.
