# Fystack wallet integration contract

## Scope
Fystack is the selected wallet-infrastructure integration for Exqpay v2 crypto receiving addresses. This document is an adapter contract and validation checklist, not a claim that any specific Fystack endpoint, chain, webhook field, or custody feature has been verified.

**No production funds or credentials may be used until provider documentation, account capability, custody responsibilities, and sandbox behavior are confirmed.**

## Required internal port

The application domain must depend on a provider-neutral interface, not Fystack request formats:

```php
interface WalletProvider
{
    public function capabilities(): ProviderCapabilities;
    public function createDepositAddress(CreateDepositAddressCommand $command): DepositAddressResult;
    public function getDeposit(ProviderDepositReference $reference): ?ProviderDepositObservation;
    public function listDeposits(DepositCursor $cursor): ProviderDepositPage;
    public function verifyWebhook(string $rawBody, array $headers): VerifiedProviderEvent;
}
```

The exact PHP types and namespaces will be finalized during implementation. Provider adapter maps vendor payloads into normalized DTOs. No provider response is trusted as an application state transition until validated and persisted.

## Address allocation requirements
For each accepted deposit intent:
1. Validate supported asset and exact network/token contract.
2. Create provider request using stable internal intent reference and idempotency key.
3. Persist request attempt before network call.
4. On success, validate returned address, network, asset, memo/tag requirement, expiry and provider reference.
5. Persist address assignment under a unique constraint.
6. Return address and QR payload to customer.
7. If response is lost, query provider using the stable request identity before attempting another allocation.

The provider must confirm whether it supports one-time addresses per intent, unique address derivation, address expiry, and address reuse prevention. If not, Exqpay must not claim one-time semantics that the provider does not guarantee.

## Asset/network catalogue
The launch asset list is BTC, ETH, SOL, USDT. Each supported network is a separate configured asset-network pair. USDT must never be treated as one chain-independent asset: record network, token contract/mint address, decimals, and chain identifier. BTC, ETH and SOL network identifiers must be explicit.

Admin can enable an asset-network pair only after adapter capability and deposit reconciliation tests pass. Unsupported networks are rejected before address creation.

## Webhook processing
1. Capture raw body and relevant headers.
2. Verify signature using provider-defined algorithm and secret; validate timestamp tolerance and replay protection.
3. Persist raw payload hash, provider event ID, signature result, and received time to durable inbox.
4. Acknowledge only after durable persistence.
5. Process asynchronously with idempotent state transitions.
6. Fetch authoritative provider record if webhook is incomplete or ambiguous.
7. Reconcile with polling and chain observation.
8. Emit outbox events after commit.

Never trust an unsigned event, client-provided tx hash, or event amount without asset/network/address verification. Store redacted payloads; encrypt or restrict raw payloads if they contain sensitive information.

## Polling and reconciliation
- Poll unresolved intents and recently observed transfers on a bounded schedule.
- Use cursor/watermark pagination where available.
- Back off on provider rate limits and transient failures.
- Reconcile webhook and polling events through the same normalized event handler.
- Detect missed events, duplicate events, stale provider records, confirmation changes and reorgs.
- Record last successful poll, next poll, provider latency, and reconciliation drift.

## Confirmation and settlement policy
Confirmation thresholds are configuration per asset-network pair and must be derived from risk and provider semantics. A provider's `confirmed` flag is not automatically equivalent to irreversible finality. Settlement requires:
- exact supported asset/network match;
- receiving address match;
- amount meets the quote/intent policy;
- sufficient confirmation/finality;
- no conflicting/reorged status;
- intent not already settled;
- atomic balanced ledger posting.

Partial, excess, late, wrong-network, token-contract mismatch and ambiguous deposits enter exception handling. Customer UI must communicate the state without claiming funds are available prematurely.

## Provider capability checklist
Before adapter implementation is certified, record:
- Fystack product and API version.
- Supported chains, token standards and exact USDT networks.
- Sandbox and test credentials availability.
- Address generation endpoint and semantics; idempotency support.
- Address format validation and memo/tag requirements.
- Deposit lookup/list endpoints and pagination behavior.
- Webhook signing, event IDs, retry policy, event ordering, and replay protection.
- Confirmation/finality and reorg semantics.
- Rate limits, timeouts, error taxonomy, maintenance behavior.
- Custody/key ownership, segregation, access controls, withdrawal rights, recovery, insurance and incident procedures.
- Fees, settlement delays, limits, supported jurisdictions, data processing and contractual terms.

## Failure policy
- Provider timeout: keep allocation pending; query by idempotency reference before retry.
- Invalid provider response: quarantine, alert operations, do not show address.
- Webhook signature failure: reject and log security event without processing.
- Duplicate event: acknowledge after durable dedupe; no duplicate posting.
- Provider outage: retain unresolved intents and surface service availability; never generate local fake addresses.
- Address/network mismatch: quarantine transfer and open exception.
