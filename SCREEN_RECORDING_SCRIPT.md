# Five-minute screen-recording script

## Before recording

- Start the API, Vite, and the database queue worker. Confirm the browser is on `http://localhost:5173`.
- Seed demo data and sign in with a local Super Admin account. Keep Stripe secrets and `.env` files off screen.
- Prepare a small CSV with a header and a few valid E.164 numbers, for example `name,phone` and `Asha,+14155550101`.
- Have the Finance and Support demo emails/passwords from your local `backend/.env` ready for the role check.

## Timeline and narration

### 0:00–0:25 — Introduce the app

**Show:** The admin sign-in page, then the organization dashboard after signing in.

**Say:** “This is Call Force AI’s super-admin panel. The backend is a Laravel API, and the frontend is a separate React and TypeScript app. The API uses Sanctum tokens and role permissions. The data here is seeded demo data.”

### 0:25–1:00 — Show roles and access

**Show:** Point out the signed-in role and available navigation. Sign out, sign in as Finance, and show finance-related navigation; then, if time permits, show Support access to agents/campaigns.

**Say:** “There are three seeded roles: Super Admin, Finance, and Support. The UI reflects permissions, while the API enforces them. Finance gets financial views; Support can manage agents and campaigns without wallet finance details.”

### 1:00–1:45 — Organizations

**Show:** Return to Super Admin. Search/filter the organization list, open an organization, point out agents and wallet/transaction details, then show a status action or CSV export.

**Say:** “Organizations support server-side search, filters, status changes, bulk actions, and CSV export. The detail view includes related agents and, for finance-authorized roles, wallet history. Money is represented in integer paise.”

### 1:45–2:25 — Agents, packages, and payment flow

**Show:** Filter agents by organization or direction; open Packages and show package purchase history. If test Stripe credentials and the Stripe CLI listener are configured, start Checkout and show the redirect/session link without exposing credentials. Otherwise, show the provider configuration state.

**Say:** “Agents capture channel, direction, voice, languages, and transfer settings. Packages snapshot price and wallet credit into purchase history. Checkout is behind a payment-provider interface, with Stripe as the current adapter.”

### 2:25–3:10 — Finance and dashboard

**Show:** Finance totals and filters, then dashboard metrics and the monthly revenue-versus-cost chart.

**Say:** “The call ledger snapshots cost and revenue per call. Profit is revenue minus cost, and summaries can be filtered by organization, agent, status, direction, date, and profit or loss. The dashboard aggregates the same data by month.”

### 3:10–4:15 — Campaigns

**Show:** Upload the prepared small CSV, show accepted/invalid/duplicate counts, start the campaign, show live progress, then pause/resume or stop it. If the worker is running, show fake dialer outcomes and a completed report.

**Say:** “Campaign imports accept CSV or XLSX, validate E.164 numbers, remove duplicates, and check numbers against active campaigns in the organization. Dispatch runs on the database queue using a fake dialer. The controls support pause, resume, and stop, and answered calls flow into the wallet and finance ledger.”

### 4:15–4:45 — Tests and idempotency

**Show:** In the backend terminal, run `php artisan test --filter=PaymentWebhookIdempotencyTest` and show the passing result. Optionally show the full suite result if it is already available.

**Say:** “The webhook verifies Stripe’s signed event, stores the provider event ID under a unique index, and applies purchase and wallet updates in one database transaction. The feature test replays the same event and confirms it credits the wallet only once.”

### 4:45–5:00 — Close with decisions

**Show:** Return to the dashboard or the README’s Decisions section.

**Say:** “The key design choices are integer paise, an append-only wallet ledger, API-enforced roles, a replaceable payment provider, and a queued fake dialer. I kept the optional audit log, two-factor authentication, and scheduled finance email out of scope.”
