# Call Force AI Super Admin

Round 1 assignment: Laravel API and separate React + TypeScript SPA.

## Decisions

- Use MySQL for app data and a separate MySQL database for feature tests.
- Keep one integer wallet balance per organization and append immutable ledger rows; lock the wallet row during balance changes.
- Snapshot per-call cost and revenue as integer minor units. Profit is revenue minus cost; call revenue is the organization wallet debit.
- Enforce Super Admin, Finance, and Support permissions in the API. The SPA only mirrors permissions in the UI.
- Simulate campaign dialing in queued jobs with configurable outcomes; no telephony integration.
- Keep Laravel and React as separate applications in backend/ and frontend/.
- Defer audit logs, two-factor authentication, and scheduled finance email until required modules are complete.

Create the MySQL app and test databases, configure backend/.env, then migrate and seed. Set SUPER_ADMIN_EMAIL and SUPER_ADMIN_PASSWORD before seeding.

## Step 1: Auth and roles

1. Create the MySQL databases (use a MySQL account with create privileges):
   `CREATE DATABASE call_force_ai CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`
   `CREATE DATABASE call_force_ai_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`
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
