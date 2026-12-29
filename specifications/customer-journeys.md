# Customer journeys

## A. Discover and calculate
1. Visitor opens the public site.
2. Server renders content from validated JSON; market ticker and calculator load cached price/rate data.
3. Visitor selects asset, amount, and display fiat.
4. Calculator returns indicative conversion, source timestamp, and stale-data indicator.
5. Visitor may proceed to customer sign-in or registration.

## B. Register and secure account
1. Customer opens auth modal and selects supported OAuth provider.
2. Backend validates OAuth state, nonce, issuer, audience, signature, and redirect.
3. Backend creates/loads a customer principal only; no admin role is accepted from OAuth claims.
4. Customer completes required profile/security steps and MFA enrollment/challenge.
5. Session is rotated after authentication; customer lands in customer shell.

## C. Sell crypto
1. Customer selects supported asset/network and enters amount.
2. API validates asset/network, limits, account eligibility, and price freshness.
3. Quote service calculates USD base value, fiat equivalent, spread, fee, and expiry using decimal arithmetic.
4. Customer accepts quote; API creates idempotent deposit intent and requests a one-time address from Fystack.
5. Address and QR are displayed with network and expiry warnings.
6. Webhook and polling adapters ingest provider observations into deduplicated events.
7. Confirmation policy moves deposit through detected/confirming/confirmed; settlement posts balanced ledger entries exactly once.
8. Customer receives notification and can inspect the immutable timeline.
9. Late, partial, excess, unsupported, or mismatched transfers enter explicit exception states and an operations queue; no silent auto-credit.

## D. Sell gift card
1. Customer chooses brand, region, denomination, and physical/e-code format.
2. Quote service creates a short-lived lock and shows net estimate.
3. Customer submits e-code or uploads front/back/receipt images.
4. Backend validates payload and file bytes, stores media privately, and creates trade with idempotency key.
5. Operations reviews; may request clarification, approve, or reject with reason.
6. Approval creates the corresponding ledger/payout workflow; customer sees status updates.
7. Repeated submission or retry cannot create duplicate trades or duplicate credits.

## E. Withdraw fiat
1. Customer adds bank account and completes beneficiary verification.
2. Verified account is added to whitelist; edits to sensitive fields trigger re-verification.
3. Customer requests withdrawal within available balance and limits.
4. Backend reserves funds atomically and creates pending withdrawal.
5. Admin reviews risk, beneficiary, ledger reservation, and payout details.
6. Approval creates payout instruction; rejection releases reservation with balanced ledger entries.
7. Payout result is reconciled; success finalizes, failure follows retry/reversal policy.
8. Customer sees status, masked destination, and references.

## F. Referral
1. Customer shares unique referral link.
2. New customer signs up with attribution token.
3. Attribution is locked to eligible first-touch/defined policy and checked for abuse.
4. Qualifying transaction finalizes.
5. Reward posts as balanced ledger movement and appears in referral activity.

## G. Security and support
- Customer views sessions, revokes a session, changes MFA, and receives security notifications.
- Customer opens support case tied to a transaction; admin clarification replies remain attached to the same case/trade.
