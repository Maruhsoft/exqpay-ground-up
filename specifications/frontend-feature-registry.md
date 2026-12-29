# Frontend feature registry — v1

## Purpose

The registry is the single frontend-facing map from a feature to its customer and administrative views, API operations, permissions, navigation placement, and live-update behavior. It is versioned independently from route implementation. The registry is descriptive configuration, never an authorization mechanism.

Canonical source: `resources/shared/registry/v1/features.js`.

## Contract

Each feature entry has:
- `id`: stable machine identifier.
- `label`: display label.
- `customer`: customer view and API mapping, or explicit `null`.
- `admin`: admin view and API mapping, or explicit `null`.
- `permissions`: permission codes required by the server for admin operations.
- `updates`: refresh policy and event topics.
- `sensitive`: whether step-up authentication or restricted rendering applies.

Role-exclusive branches MUST be `null`, not omitted. A null branch means the feature is not part of that role's UI. It does not grant or deny server access; route guards and application policies remain authoritative.

## Registry shape

```js
export const featureRegistry = Object.freeze({
  version: 'v1',
  features: {
    deposits: {
      id: 'deposits',
      label: 'Crypto deposits',
      customer: {
        route: '/app/deposits',
        view: 'customer/deposits',
        endpoints: {
          list: 'GET /api/v1/customer/deposits',
          detail: 'GET /api/v1/customer/deposits/{id}',
          quote: 'POST /api/v1/customer/deposits/quotes',
          create: 'POST /api/v1/customer/deposits'
        }
      },
      admin: {
        route: '/admin/deposits',
        view: 'admin/deposits',
        endpoints: {
          list: 'GET /api/v1/admin/deposits',
          detail: 'GET /api/v1/admin/deposits/{id}',
          reconcile: 'POST /api/v1/admin/deposits/{id}/reconcile',
          resolve: 'POST /api/v1/admin/deposits/{id}/resolve-exception'
        }
      },
      permissions: ['deposits.read', 'deposits.reconcile', 'deposits.resolve_exception'],
      updates: { mode: 'event_then_poll', topic: 'deposit.status', fallbackSeconds: 30 },
      sensitive: true
    },
    adminSecurity: {
      id: 'adminSecurity',
      label: 'Administrative security',
      customer: null,
      admin: {
        route: '/admin/security',
        view: 'admin/security',
        endpoints: {
          sessions: 'GET /api/v1/admin/sessions',
          revoke: 'DELETE /api/v1/admin/sessions/{id}'
        }
      },
      permissions: ['security.sessions.read', 'security.sessions.revoke'],
      updates: { mode: 'poll', fallbackSeconds: 60 },
      sensitive: true
    },
    customerPreferences: {
      id: 'customerPreferences',
      label: 'Preferences',
      customer: {
        route: '/app/settings/preferences',
        view: 'customer/preferences',
        endpoints: { read: 'GET /api/v1/customer/preferences', update: 'PATCH /api/v1/customer/preferences' }
      },
      admin: null,
      permissions: [],
      updates: { mode: 'none' },
      sensitive: false
    }
  }
});
```

The snippet illustrates the contract. The actual registry must contain every feature in the wiring matrix and be validated by automated tests.

## Required feature coverage

| Feature | Customer branch | Admin branch |
|---|---|---|
| Public content, ticker, quote preview | Public read surface | Content and feed administration |
| Authentication and sessions | Customer OAuth, MFA, own sessions | Admin credentials, MFA, own/admin session controls |
| Fiat currencies | Read/select preferences | Configure currencies and payout availability |
| Pricing | Preview and accept customer quotes | Sources, rules, spreads, fees, quote locks |
| Crypto deposits | Create and track own deposits | Monitor, reconcile, resolve exceptions |
| Gift cards | Catalogue, quote, submit, media, clarification | Catalogue management, review, decision, clarification |
| Bank accounts | Manage and verify own beneficiaries | Exception oversight and policy |
| Withdrawals | Request, view, cancel eligible request | Approve, reject, reconcile and record payout evidence |
| Ledger and transactions | Own balances and history | Ledger inspection and reconciliation |
| Referrals | Own referral activity and rewards | Rules, abuse review and reward controls |
| Notifications | Own inbox and preferences | Templates, delivery health and inspection |
| Support | Own cases and messages | Queue, assignment, replies and closure |
| Profile and media | Own profile/avatar | Platform media management |
| Security and audit | Own security history and sessions | Audit search, security controls |
| Roles, permissions, treasury, system settings | null | Admin-only |
| Customer preferences | Customer-only | null |

## Runtime rules

1. Resolve the registry version at application bootstrap; do not mix endpoint mappings from different versions.
2. UI visibility is convenience only. Every API request is independently authenticated and authorized.
3. Customer API clients are bound to the customer guard and customer namespace. Admin clients use the admin guard and admin namespace. Never dynamically switch guard based on a client-supplied role.
4. Never expose admin endpoint mappings in customer-delivered registry payloads. The full registry is a build-time source; role-specific projections are generated server-side.
5. A customer OAuth identity cannot be upgraded to an admin principal by profile fields, email equality, claims supplied by the browser, or registry data.
6. Endpoint identifiers are symbolic constants resolved by the API client. Do not construct paths from untrusted user input.
7. Every mapped endpoint must exist in the API contract and have a matching route, permission/ownership rule, and acceptance test.
8. Navigation entries derive from the same feature IDs but are filtered by the authenticated shell and server-provided capabilities.
9. Live update topics contain opaque resource identifiers only; every event subscription is scoped and authorized server-side.
10. Registry changes require a versioned change note and compatibility tests.

## API client separation

Use two independently configured clients:
- `customerApi`: customer session transport, customer CSRF context, customer route allowlist.
- `adminApi`: admin session transport, admin CSRF context, admin route allowlist and permission-aware error handling.

Neither client accepts a caller-provided role argument. The server decides the principal from the authenticated session.

## Validation gates

- Registry schema test: required keys, stable IDs, valid route/view names, allowed update modes.
- Null-branch test: explicitly role-exclusive features have a null opposite branch.
- Endpoint parity test: every registry endpoint exists in the API inventory and vice versa for UI-backed routes.
- Authorization test: customer credentials cannot access admin routes; admin routes require named permissions.
- Projection test: customer bootstrap payload contains no admin routes, labels, or permissions.
- Navigation test: each visible navigation item resolves to a feature with a non-null branch for that shell.
- Contract test: every feature in the wiring matrix is represented exactly once or explicitly grouped.
