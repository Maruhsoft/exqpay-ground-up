# Feature-domain grouping

Customer and administrator experiences are role-specific presentations of shared business domains. Grouping is consistent across navigation, frontend modules, and backend application/domain modules. A screen is never an authorization boundary; every backend use case enforces principal and permission policies.

## Customer portal groups

| Navigation group | Modules | Responsibility |
|---|---|---|
| Overview | Dashboard, balances summary, activity snapshot | Account overview |
| Trade | Crypto sale/deposit, gift-card sale, quotes | Create and track a sale |
| Assets | Asset holdings, asset details, deposit history | View positions and asset actions |
| Withdrawals | Bank accounts, withdrawal requests, payout history | Manage fiat payout destinations |
| Transactions | Unified history, details, receipts | Explain financial events |
| Rewards | Referrals, attribution, reward history | Manage referral activity |
| Support | Support cases, messages, help content | Resolve customer issues |
| Account & Security | Profile, MFA, sessions, password, notification preferences | Manage identity and security |

## Administrator portal groups

| Navigation group | Modules | Responsibility |
|---|---|---|
| Overview | Operations dashboard, queue aging, service health | Operational awareness |
| Trade Operations | Crypto deposits, provider events, gift-card reviews | Resolve trade workflows |
| Finance & Treasury | Withdrawals, payout instructions, treasury, reconciliation, ledger | Control financial movement |
| Customers | Customer search, profile, status, sessions, risk context | Manage customer accounts |
| Catalogue & Pricing | Assets, networks, gift-card catalogue, currencies, pricing rules | Configure products and rates |
| Support | Cases, assignments, customer communications | Resolve support cases |
| Content & Media | Public content, brand media, upload review | Manage content and media |
| Security & Access | Admin accounts, roles, permissions, MFA recovery, sessions | Govern privileged access |
| Reports & Audit | Audit events, operational reports, exports | Evidence platform activity |
| Platform Settings | Integrations, feature flags, notifications, configuration | Govern platform operations |

## Backend domain modules

Backend modules are grouped by business capability, not by initiating role:

- Identity & Access: customer/admin identity, authentication, sessions, MFA, roles, permissions, security events.
- Trade: crypto deposits, gift-card trades, quotes, review workflows.
- Financial: ledger, balance projections, withdrawals, payouts, treasury, reconciliation, fees.
- Catalogue & Pricing: assets, networks, gift-card catalogue, currencies, market data, pricing.
- Customer Operations: profiles, referrals, support, notifications.
- Platform Operations: content, media, integrations, webhooks, jobs, reporting, audit, settings.

Customer and admin application modules expose distinct use cases/controllers and policies over these domains. For example, a customer creates a withdrawal request; a finance admin approves it. Both use the Financial domain through different application use cases and authorization checks. They do not share a controller or trust boundary.

## Frontend module layout

    resources/
      shared/components/ icons/ styles/ registry/
      customer/shell/ navigation/ modules/{overview,trade,assets,withdrawals,transactions,rewards,support,account-security}/
      admin/shell/ navigation/ modules/{overview,trade-operations,finance-treasury,customers,catalogue-pricing,support,content-media,security-access,reports-audit,platform-settings}/

## Backend module layout

    app/
      Auth/{Customer,Admin}/
      Domain/{Identity,Trade,Financial,Catalogue,Pricing,CustomerOperations,PlatformOperations}/
      Application/Customer/{Identity,Trade,Assets,Withdrawals,Transactions,Rewards,Support}/
      Application/Admin/{Identity,TradeOperations,FinanceTreasury,Customers,CataloguePricing,Support,ContentMedia,SecurityAccess,ReportsAudit,PlatformSettings}/
      Infrastructure/{Persistence,Providers,MarketData,Media,Notifications,Observability}
    routes/api/v1/{public,customer,admin,webhooks}.php

## Icon standard

Use Lucide consistently across public, customer, and admin interfaces. Pin a specific package version when the frontend build is introduced; do not mix emoji, arbitrary Unicode glyphs, or multiple icon libraries. Icons are decorative when adjacent text already names the action. Icon-only controls require accessible labels/tooltips and visible keyboard focus. Use consistent 16/18/20/24px sizing and stroke weight. Navigation labels remain visible; icons support scanning rather than replacing text.

Semantic mapping: overview layout-dashboard; trade arrow-left-right; assets wallet; withdrawals landmark; transactions receipt-text; rewards gift; support life-buoy; account/security shield-check; customers users; finance banknote; catalogue blocks; reports/audit clipboard-list; settings settings; notifications bell; search search; filters sliders-horizontal; upload upload; pagination chevron-left/chevron-right.
