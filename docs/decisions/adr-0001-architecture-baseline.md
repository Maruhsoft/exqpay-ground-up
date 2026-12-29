# ADR-0001: Exqpay v2 architecture baseline

- **Status:** Accepted as project direction; implementation details remain subject to the documented validation gates.
- **Date:** 2026-12-29

## Context
The legacy application has accumulated coupled workflows and mixed concerns. V2 must provide modular boundaries, independently testable domain behavior, and explicit customer/admin workflow wiring without introducing a heavy PHP framework.

## Decision
- Use framework-free modular PHP and PDO/MySQL.
- Use a versioned REST API under `/api/v1`.
- Keep customer and admin principals, sessions, route guards, and frontend shells separate.
- Keep USD as the internal pricing base and support configurable fiat display/payout currencies.
- Use Fystack behind a provider-neutral wallet port for crypto receiving.
- Use immutable double-entry ledger postings as financial source of truth.
- Use JSON-backed public content rendered by a lightweight PHP engine.
- Keep media behind a storage interface with private-by-default access.
- Use BCMath decimal strings for financial calculations.
- Complete specification and acceptance criteria before application implementation.

## Consequences
- More explicit contracts and tests are required up front.
- Provider-specific assumptions cannot leak into domain logic.
- Ledger and quote snapshots are foundational dependencies for all financial workflows.
- Legacy code is consulted for business behavior only; it is not copied into v2.
