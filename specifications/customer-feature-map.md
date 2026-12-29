# Customer feature map

## 1. Public discovery
- Home page with live market ticker and fiat selector.
- Crypto conversion calculator using USD as the internal base and selected fiat for display.
- Supported crypto and gift-card catalogue, fees/spreads disclosure, how-it-works, FAQs, policies, and support entry.
- Public content is data-driven from validated JSON content documents rendered by the PHP page engine.
- Public pages expose no authenticated account or administrative data.

## 2. Identity and account
- Customer sign-up and login through modal-based customer authentication.
- Customer OAuth only, routed through `POST /api/v1/auth/customer/oauth`.
- MFA enrollment, challenge, recovery codes, and trusted-device/session management.
- Profile details, avatar upload, security settings, active sessions, and logout-all.
- OAuth identities are permanently scoped to customer principals; role elevation is never derived from provider claims.

## 3. Crypto sale / deposit
- Select BTC, ETH, SOL, or USDT and the supported network/asset pair.
- Enter the amount to sell; show indicative USD value, selected fiat equivalent, spread, fees, and estimated payout.
- Request a time-limited quote; display lock expiry/countdown and explicit terms.
- Create one deposit intent and request a unique, one-time receiving address from the Fystack adapter.
- Show address, network, exact asset, QR code, minimum/maximum constraints, and expiry.
- Detect transfers from authenticated webhooks and reconciliation polling; show confirmations and settlement state.
- No customer proof upload for crypto. A deposit is credited only after provider/on-chain evidence satisfies policy.
- Show quote expiry, late/under/over-payment handling, rejected/expired states, and support reference.

## 4. Gift-card sale
- Choose brand, region, denomination/currency, and card format.
- Select e-code entry or physical card submission.
- Request short-lived rate lock; show expiry, expected payout, fees, and terms.
- E-code submission with protected handling and redaction.
- Physical submission supports front/back card images and receipt images, multiple uploads, preview, and removal before submission.
- Submit trade; track review, clarification, approval, rejection, and payout.
- Customer can respond to admin clarification without creating duplicate trades.

## 5. Fiat payout
- Add bank account, select bank, enter account number, resolve/verify beneficiary, and confirm ownership/terms.
- Only verified and active whitelisted accounts are eligible for payout.
- Request withdrawal against available ledger balance, select fiat currency and destination.
- Show fees, net amount, status, reference, and payout history.
- Admin approval is default; automated payout may be enabled per currency/rail only after controls and provider adapter validation.
- Customer can cancel only while the request remains in a cancellable pre-processing state.

## 6. Transactions and ledger views
- Unified history with filters for crypto deposits, gift-card trades, withdrawals, status, date, asset, and reference.
- Transaction detail timeline with amounts, quote, fees, event history, and payout destination masking.
- Customer-visible balance is derived from posted ledger entries and clearly separates available, reserved, and pending amounts.

## 7. Referrals
- Unique referral link/code.
- Attribution tracking, eligibility terms, referral activity, and reward ledger entries.
- No self-referral or duplicate attribution; rewards post only after qualifying transaction finality.

## 8. Support and notifications
- In-app notifications for deposit, trade, withdrawal, security, and referral events.
- Support case creation linked to a transaction where relevant.
- Email is optional notification/verification infrastructure; disabling email verification must not silently disable other account security controls.

## 9. Cross-cutting experience
- Dark-mode-first responsive interface; accessible contrast and keyboard-operable dialogs.
- Distinct customer shell; one primary responsibility per view.
- Modal for short substeps; dedicated page for substantial workflows.
- Automatic refresh/push updates with safe polling fallback and visible last-updated state.
