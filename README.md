# Call Force AI Super Admin

Laravel 13 API and a separate React + TypeScript admin SPA for the Round 1 Call Force AI assignment. Runtime: PHP 8.4, MySQL, Sanctum, Spatie Laravel Permission, Stripe Checkout (test mode), and the database queue.

## Quick setup

Run the commands from a shell with PHP 8.4, Composer, Node.js/npm, and MySQL available. The examples use the `call_force_ai` database. Change all example passwords before using this outside a disposable local environment.

1. Create the local database and database user (or use an existing MySQL user):

   ```sh
   mysql -u root -p -e "CREATE DATABASE call_force_ai CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE USER IF NOT EXISTS 'call_force_user'@'127.0.0.1' IDENTIFIED BY 'choose-a-local-password'; GRANT ALL PRIVILEGES ON call_force_ai.* TO 'call_force_user'@'127.0.0.1';"
   ```

2. Copy the backend environment template:

   ```sh
   cd backend && cp .env.example .env
   ```

3. Edit `backend/.env`: set `DB_USERNAME`/`DB_PASSWORD` to your MySQL account, set distinct passwords for the three seeded users, and add Stripe **test-mode** keys only if exercising Checkout. Keep secrets in `.env`, never in Git.

4. Install backend dependencies, generate the app key, migrate, and seed roles, demo users, and fake data:

   ```sh
   cd backend && composer install && php artisan key:generate && php artisan migrate --seed
   ```

5. Install the separate SPA (the default API URL is `http://localhost:8000/api`; set `VITE_API_URL` in `frontend/.env` only if it differs):

   ```sh
   cd frontend && npm install
   ```

6. Start the Laravel API in a terminal:

   ```sh
   cd backend && php artisan serve
   ```

7. Start Vite in another terminal:

   ```sh
   cd frontend && npm run dev
   ```

8. Start the database queue worker in another terminal (campaign dialing uses it):

   ```sh
   cd backend && php artisan queue:work --tries=3
   ```

### Monthly finance email

Reports are sent manually; no scheduler is configured. Set `FINANCE_MONTHLY_REPORT_RECIPIENTS` in `backend/.env` to comma-separated addresses, or leave it blank to send to active Finance users. Each completed month is recorded once; a period already marked sent is skipped to prevent duplicate emails.

For immediate sending with transport errors shown in the command output:

```sh
cd backend
php artisan finance:dispatch-monthly-report --period=2026-11 --sync
```

Replace the period with any completed month that has not already been sent. `--sync` runs the delivery immediately and does not require the queue worker. To queue it instead, omit `--sync`; the database queue worker must be running. If a queued delivery fails, inspect `php artisan queue:failed` and `storage/logs/laravel.log`.

The local mailer defaults to `log`, so messages are written to Laravel’s log. For Mailtrap testing, use credentials from **Email Sandbox → Integration → SMTP**; sandbox messages are captured in its inbox and do not reach real recipients. For real delivery, use Mailtrap **Email API/SMTP → Sending Domains**, verify a domain you own, and copy the SMTP credentials shown for that domain. Mailtrap’s live SMTP settings look like this:

```env
MAIL_MAILER=smtp
MAIL_HOST=live.smtp.mailtrap.io
MAIL_PORT=587
MAIL_USERNAME=api
MAIL_PASSWORD=your_mailtrap_token
MAIL_SCHEME=
MAIL_FROM_ADDRESS=finance@your-verified-domain.com
MAIL_FROM_NAME="Call Force AI"
FINANCE_MONTHLY_REPORT_RECIPIENTS=you@example.com
```

Keep the token in `.env`, never in Git. See [Mailtrap’s SMTP instructions](https://github.com/mailtrap/mailtrap-docs/blob/main/documentation/email-api-smtp/smtp-integration.md) and [sending-domain setup](https://docs.mailtrap.io/getting-started).

The app is at `http://localhost:5173`; the API is at `http://localhost:8000`. For Stripe webhook testing, additionally run `stripe listen --forward-to http://localhost:8000/api/payments/webhook` and copy its `whsec_...` value into `STRIPE_WEBHOOK_SECRET` in `backend/.env`.

## Seeded test logins

`php artisan migrate --seed` creates these local accounts from the matching variables in `backend/.env`. The values below are development defaults from `.env.example`; change them before the first seed if needed.

| Role | Email | Example password |
|---|---|---|
| Super Admin | `admin@callforceai.test` | `ChangeMe-123456` |
| Finance | `finance@callforceai.test` | `ChangeMe-Finance-123456` |
| Support | `support@callforceai.test` | `ChangeMe-Support-123456` |

Configure custom emails/passwords with `SUPER_ADMIN_EMAIL`, `SUPER_ADMIN_PASSWORD`, `FINANCE_USER_EMAIL`, `FINANCE_USER_PASSWORD`, `SUPPORT_USER_EMAIL`, and `SUPPORT_USER_PASSWORD` before seeding. The seeder reuses existing users and syncs their role; it does not reset an existing user’s password.

## What is included

- Sanctum login and API permission enforcement for Super Admin, Finance, and Support.
- Append-only admin audit history for authenticated write actions, viewable only by Super Admin.
- Queued monthly finance email with integer-paise totals and per-organization revenue, cost, profit/loss, and margin.
- Super Admin staff-user CRUD with Finance/Support assignment and checkable direct permission grants; Super Admin cannot be assigned through the user form or API.
- Organization and agent management; packages, purchase history, Stripe Checkout, and idempotent wallet credits.
- Agent phone numbers are optional and validated in E.164 format.
- Stripe test credentials can be configured in the Super Admin payment settings; database values are encrypted at rest and the UI returns only a masked publishable-key suffix.
- Stripe INR Checkout requires a package price of at least 50 paise (₹0.50). Successful Checkout creation redirects directly to Stripe-hosted Checkout.
- Finance call ledger, exports, organization summaries, and dashboard metrics.
- CSV/XLSX campaign import with E.164 outbound numbers and preserved contact context/custom columns, database queue dispatch, fake dialer outcomes, controls, progress, and CSV reports.
- Demo data: 50 organizations, 200 agents, 20,000 fake calls with matching wallet debit entries, wallet credits, and sample campaigns. The seeder skips demo records in production.

Run backend tests from `backend/` with:

```sh
php artisan test
```

The feature suite uses `call_force_ai` and wraps its database work in transactions. Useful focused checks:

```sh
php artisan test --filter=PaymentWebhookIdempotencyTest
php artisan test --filter=FinanceTotalsTest
php artisan test --filter=CampaignControlTest
```

The Stripe replay test sends the same valid signed event twice and checks the wallet is credited once. Webhook event IDs are unique by gateway; event recording, purchase update, wallet lock/balance change, and append-only wallet transaction write share a database transaction.

## Schema and wallet notes

Migrations in `backend/database/migrations/` define the schema. Money is stored as integer paise. Each organization gets one wallet automatically, plus append-only credit/debit transaction snapshots (amount and balance after). `WalletService` locks the wallet row and writes the matching transaction atomically. A unique reference pair prevents applying one purchase/call twice. Call costs and revenue are immutable per-call snapshots; profit is revenue minus cost.

Indexes support the common lookup paths: organization email and status/date listing; wallet history and polymorphic references; agent organization/status; active package listing; organization/status purchase history; unique checkout idempotency and gateway references; unique `(gateway, event_id)` webhook delivery; call finance filters by organization, agent, status, and time; campaign history and active-agent checks; and contact deduplication, queue status, and active-number conflict checks. Foreign keys preserve purchase/finance history, cascade campaign contacts with their campaign, and connect agents, wallets, calls, and campaigns to their owning records. Sanctum and Spatie migrations include their token and permission lookup indexes.

## Decisions

- Use MySQL `call_force_ai` for application data and feature tests; tests use transactions to roll back their fixtures.
- Keep Laravel API and React/Vite SPA as separate apps; use Sanctum bearer tokens and Spatie roles/permissions, enforced on the API.
- Seed one local login for each role. Keep example credentials disposable and configure real local passwords in `.env`.
- Store all money as integer paise. Keep the wallet balance as the current total and append immutable transaction rows for every credit/debit; lock the wallet during updates.
- Keep the existing `balance_paise` and `amount_paise` names to make the integer currency unit explicit. Enforce one ledger row per polymorphic reference with a database unique index.
- Allow a completed call to debit below zero so fake call completion is never blocked by a low wallet balance; the negative balance remains visible for staff follow-up.
- Record administrative write actions with actor, route, target, response code, IP, and changed field names; omit submitted values so passwords, gateway secrets, and personal data are not copied into the audit trail. Restrict audit history to Super Admin.
- Let Support view wallet balances but restrict transaction history to Super Admin and Finance. Provide no API for direct balance edits.
- Credit a wallet only after a signed webhook or a server-verified successful Stripe Checkout session. Route payment orchestration through a provider contract so another gateway can be added as an adapter.
- Store gateway credentials encrypted in the database when configured in the admin panel; display only a masked publishable-key suffix. Environment credentials remain supported for local/test setup.
- Snapshot each fake dial attempt in the call ledger. Unanswered/declined/failed attempts have zero billed cost and revenue; answered calls carry the configured cost and wallet debit. Profit is revenue minus cost and margin is returned in basis points.
- Simulate telephony with queued campaign jobs. Staff create campaigns on behalf of a selected organization; there is no separate customer organization login. Use a configurable fake dialer, organization concurrency limit, E.164 numbers, upload caps, and per-agent active-campaign guard.
- Add an append-only audit log for authenticated staff writes;
- Dispatch the previous complete month's finance report to configured addresses or active Finance users; use one unique report row per month to prevent duplicate sends. Keep local mail delivery on the log driver until SMTP is configured.
