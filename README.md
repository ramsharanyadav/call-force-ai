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
5. Start the API with `php artisan serve`. Run API authorization feature tests with `php artisan test`; tests use only `call_force_ai_test`.

Suggested commit: `feat(auth): add Sanctum auth and role permissions`
