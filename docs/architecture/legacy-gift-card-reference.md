# Legacy gift-card workflow reference

**Reference repository:** `Maruhsoft/exqpay-php`, branch `main`. This document records reusable business concepts only. Exqpay v2 must not copy the legacy implementation or its persistence model wholesale.

## Observed legacy concepts
The legacy sell flow in `app/gift_card_marketplace.php` includes:
- quote keys differentiated by brand, issuing country, card format, face currency and denomination, with an optional ANY-denomination fallback;
- administrator-maintained sell rates and a rate freshness check;
- short-lived quote references and payout snapshots;
- separate e-code and physical-card handling (physical cards can be submitted without a code);
- staged proof uploads, random storage names, MIME/image validation and private storage;
- customer-owned media retrieval and admin review access;
- abandoned staged upload cleanup;
- admin review metadata (reviewer, timestamp, note).

The legacy E2E journey catalogue describes selecting brand/region/currency/card type/value, entering card details, uploading proof, validating duplicate submissions, and admin review/payout.

## Adopt in v2
- Rate key dimensions: brand, issuing region, format, face currency, denomination.
- Explicit quote reference, immutable rate snapshot, expiry and customer binding.
- Physical card may be evidence-first without requiring an e-code.
- Multiple purpose-labelled images: front, back, receipt, and optional supporting evidence.
- Private media storage and strict owner/admin access checks.
- Staged upload lifecycle and cleanup of unattached/abandoned files.
- Admin review, clarification, approval/rejection, reviewer identity, timestamp and reason.
- Duplicate submission detection and audit.

## Improve / replace in v2
- Persist quotes in relational tables with immutable pricing versions rather than settings-key snapshots.
- Use a USD base valuation and explicit fiat FX snapshot, not only direct NGN-per-face-unit settings.
- Separate quote lock from trade record; lock expiry is enforced server-side.
- Use a media-object abstraction with checksum, detected MIME, scan state, dimensions, purpose and storage backend.
- Validate file signatures and decode/re-encode images; enforce pixel and decompression limits.
- Store e-code/PIN in authenticated encryption with key versioning; never return secrets in ordinary detail API responses.
- Make trade state transitions explicit and transactional; no generic controller CRUD action for privileged decisions.
- Require mandatory decision reasons and optimistic state/version checks.
- Use idempotency keys and ledger postings for settlement; do not mutate customer balance fields.
- Enforce customer/admin access through policy services and signed, short-lived media access.
- Keep media and sensitive data out of public URLs, logs, analytics and audit payloads.

## Known implementation caution
The legacy schema uses a single proof linkage in parts of the sell flow and settings-based quote snapshots. V2 explicitly supports multiple images and normalized quote/media tables. The legacy implementation is a source of domain behavior, not a schema template.
