# Call Force AI Super Admin

Round 1 assignment: Laravel API and separate React + TypeScript SPA.

Runtime baseline: PHP 8.4 and Laravel 13.

## Decisions

- Use MySQL `call_force_ai` for app data and feature tests. Feature tests use database transactions so local records are rolled back after each test.
- Keep one integer wallet balance per organization and append immutable ledger rows; lock the wallet row during balance changes.
- Snapshot per-call cost and revenue as integer minor units. Profit is revenue minus cost; call revenue is the organization wallet debit.
- Enforce Super Admin, Finance, and Support permissions in the API. The SPA only mirrors permissions in the UI.
- Simulate campaign dialing in queued jobs with configurable outcomes; no telephony integration.
- Keep Laravel and React as separate applications in backend/ and frontend/.
- Route all payment work through a provider contract; Stripe is the first adapter, and a new gateway can be registered without changing checkout or wallet-credit orchestration.
- Credit a wallet only for a verified successful payment event. Store processed gateway event IDs uniquely and record the wallet credit in the same database transaction.
- Store per-call cost and revenue snapshots in integer paise. Profit is revenue minus cost; margin is profit divided by revenue and is returned as integer basis points.
- The fake campaign dialer bills each answered call up to a whole minute, debits revenue from the organization wallet, and snapshots both revenue and cost in the call ledger. Local rates default to 150 and 100 paise per minute, configurable in `.env`.
- Defer audit logs, two-factor authentication, and scheduled finance email until required modules are complete.

Create the MySQL app database, configure backend/.env, then migrate and seed. Set SUPER_ADMIN_EMAIL and SUPER_ADMIN_PASSWORD before seeding.

## Step 1: Auth and roles

1. Create the MySQL databases (use a MySQL account with create privileges):
   `CREATE DATABASE call_force_ai CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`
2. In `backend/`, copy `.env.example` to `.env`, set MySQL credentials and change the seeded admin password.
3. Run `composer install`, `php artisan key:generate`, and `php artisan migrate --seed`.
4. In `frontend/`, run `npm install`, copy `.env.example` to `.env`, then run `npm run dev`.
5. Start the API with `php artisan serve`. Run API authorization feature tests with `php artisan test`; tests use only `call_force_ai`.

Suggested commit: `feat(auth): add Sanctum auth and role permissions`

## Step 2: Organizations

- Organization records use active/inactive status plus soft deletion. Feature availability is stored as booleans.
- Wallet balances use integer paise. Wallet transactions store immutable credit/debit snapshots; finance fields are returned only to Finance and Super Admin.
- The initial agents table exists so organization detail pages can list agents; agent management is Module 3.
- Run `cd backend && php artisan migrate`, then `php artisan db:seed --class=RolePermissionSeeder` to add the organization export permission to existing roles.
- Run the SPA with `cd frontend && npm run dev`.

Suggested commit: `feat(organizations): add management, filters, and export`

## Step 3: Agents

- Agents belong to one organization and store status, inbound/outbound direction, SIP/web channel, voice, language list, and call-transfer settings.
- Support and Super Admin can manage agents. Finance can read agent records only.
- Run `cd backend && php artisan migrate`, then start the API and frontend as in the prior steps.

Suggested commit: `feat(agents): add agent management and filters`

## Step 4: Packages and purchase history

- Packages store integer paise for both listed price and wallet credit. Purchase rows snapshot organization/package names, amounts, and currency so later edits do not rewrite history.
- Purchase history is read-only in this step; checkout and wallet crediting happen in Module 5 after a successful Stripe webhook.
- Run `cd backend && php artisan migrate`; run `php artisan db:seed --class=RolePermissionSeeder` if roles were seeded before this step.
- Package management and purchase history are available to Finance and Super Admin.

Suggested commit: `feat(packages): add package catalog and purchase history`

## Step 5: Payments

- Configure `PAYMENT_PROVIDER`, `FRONTEND_URL`, `STRIPE_KEY`, `STRIPE_SECRET`, and `STRIPE_WEBHOOK_SECRET` in `backend/.env`. Use Stripe test keys only for local development; `.env.example` contains placeholders.
- Checkout creation snapshots package price and credit in integer paise. Stripe Checkout receives the purchase ID as metadata and an idempotency key.
- The unauthenticated webhook endpoint verifies Stripe's timestamped signature, amount, payment status, and provider before crediting the wallet. A unique gateway/event ID and wallet transaction idempotency key prevent duplicate credits.
- Gateway configuration API returns whether credentials are configured and only a masked publishable key. Secret and webhook keys remain server-side in environment configuration.
- Run `cd backend && php artisan migrate`, then `php artisan serve`. In a second terminal run `stripe listen --forward-to http://localhost:8000/api/payments/webhook` and copy the printed webhook secret into `STRIPE_WEBHOOK_SECRET`. Start the frontend with `cd frontend && npm run dev`.
- The payment replay feature test is `php artisan test --filter=PaymentWebhookIdempotencyTest`.

Suggested commit: `feat(payments): add provider-based Stripe checkout and wallet webhook`

## Step 6: Finance

- The call ledger stores organization/agent references, direction, status, duration, and per-call cost/revenue snapshots in integer paise. Profit is derived as revenue minus cost; margin is returned in basis points.
- Finance and Super Admin can read filtered call rows, totals, and organization summaries. Finance export permission controls CSV download.
- Filters include organization, agent, status, direction, date range, and profit/loss/break-even. CSV export uses the same filters and quotes potentially formula-leading names.
- Run `cd backend && php artisan migrate`. Run the totals test with `php artisan test --filter=FinanceTotalsTest`.
- Finance UI is linked from the main organization, agent, and package navigation.

Suggested commit: `feat(finance): add call ledger, totals, and CSV export`

## Step 7: Dashboard

- `GET /api/dashboard` returns active and inactive organization counts, active agents, calls this month, revenue, cost, and profit. It is protected by `dashboard.view`.
- The monthly chart returns twelve month buckets with integer paise revenue, cost, and profit totals. It aggregates in SQL and fills months with no calls as zero.
- The SPA renders the comparison as an accessible responsive SVG chart and exposes the dashboard link only to users with the dashboard permission.
- Run `cd backend && php artisan route:list --path=dashboard`, then start the existing API and frontend development servers.

Suggested commit: `feat(dashboard): add platform metrics and monthly chart`

## Step 8: Campaigns

- Campaign uploads accept CSV and XLSX (`name` optional; `phone`, `phone_e164`, or `number` required), are capped at 10 MB and 20,000 contacts, validate E.164 numbers, and report invalid, duplicate, and active-campaign-conflict rows.
- Starting or resuming dispatches database queue jobs. The fake dialer produces answered, declined, unanswered, or failed outcomes. Answered calls complete asynchronously and are added to the finance ledger.
- Organization call concurrency defaults to two and is configurable with `CAMPAIGN_ORG_CONCURRENCY_LIMIT`. Only one running or paused campaign can use an agent. A number cannot be present in two active campaigns for the same organization.
- Pause, resume, stop, history filters, contact progress, and per-campaign reports are available from the Campaigns page. Stop cancels pending and in-flight contacts.
- Set fake dialer rates with `CAMPAIGN_COST_PER_MINUTE_PAISE` and `CAMPAIGN_REVENUE_PER_MINUTE_PAISE`; revenue is debited from the wallet. Start a worker with `cd backend && php artisan queue:work --tries=3`.
- Apply the migration with `cd backend && php artisan migrate`. Campaign control feature tests are `php artisan test --filter=CampaignControlTest`.

Suggested commit: `feat(campaigns): add queued campaigns with fake dialer controls`

## Step 9: Demo seed data

- `DatabaseSeeder` creates 50 deterministic demo organizations with wallets, four agents per organization (200 total), and 20,000 idempotently keyed demo wallet-credit transactions.
- It also creates completed, stopped, and draft sample campaigns. Completed sample contacts have matching wallet debits and call-ledger entries so Finance and Dashboard show realistic data.
- The demo seeder is safe to rerun and skips itself in production. Run `cd backend && php artisan db:seed` to seed roles, the local Super Admin, and demo records.

Suggested commit: `feat(seed): add organizations, agents, transactions, and campaigns`
