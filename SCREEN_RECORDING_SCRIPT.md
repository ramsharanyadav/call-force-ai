# Five-minute screen recording: Call Force AI

Use the **Say (copy this)** text as your narration. The **Show** lines are silent screen actions. Keep the pace conversational; skip a sentence if a page takes time to load.

## Before recording

- Start the Laravel API, Vite SPA, and `php artisan queue:work --tries=3`. Sign in as the seeded Super Admin.
- Confirm the database is seeded: 50 organizations, 200 agents, 20,000 fake calls, wallet transactions, and sample campaigns.
- Prepare a small fake CSV with `name,phone,context,segment` headers and two or three E.164 numbers. Use fake numbers only.
- Before recording, make one harmless organization or staff edit so the audit log has an event to show. Use a month not already marked sent for the email demo.
- If showing Stripe, configure test-mode credentials and the Stripe CLI webhook listener. Never show credentials or `.env` values.
- If showing email, configure Mailtrap Sandbox or a safe test recipient, then choose a completed month not already marked sent. Never show SMTP tokens.
- Have the test terminal ready. Show results only if the commands pass in your environment.

## Timed walkthrough and exact narration

### 0:00–0:25 — Introduce the project

**Show:** Sign-in page, then sign in and land on the dashboard.

**Say (copy this):**

> “This is Call Force AI, a super-admin panel for an AI calling platform. It uses a Laravel API and a separate React and TypeScript application. Staff authenticate with Sanctum, and roles and permissions are enforced by the API. I’m using fake seeded data throughout this demo.”

### 0:25–0:55 — Roles, staff, and audit history

**Show:** Open **Staff users**. Point out the role selector and permission checkboxes. Open **Audit log** beside **Add staff user**. Mention that Super Admin cannot be assigned through staff-user creation. Show one recorded event if available.

**Say (copy this):**

> “The three roles are Super Admin, Finance, and Support. Super Admin can create Finance and Support accounts and add permissions, but cannot create another Super Admin from this form. The API checks permissions independently of the interface. The Super Admin audit log records staff write actions, their target, result, and changed field names; it omits submitted values such as passwords and payment secrets.”

### 0:55–1:40 — Dashboard and organizations

**Show:** Return to **Dashboard**. Point to organization and agent counts, calls this month, revenue, cost, profit, and the monthly revenue-versus-cost chart. Open **Organizations**, demonstrate search or a filter, then open one organization’s detail. Show its agents and wallet balance. If authorized, show transaction history. Point out status, bulk, or CSV actions without performing a destructive action.

**Say (copy this):**

> “The dashboard summarizes active and inactive organizations, active agents, calls this month, revenue, cost, and profit, with a monthly revenue-versus-cost chart. Organization lists use server-side pagination and support search, status, date, and SMS, call-transfer, and caller-memory filters. Staff can create and edit organizations, activate or deactivate them, soft-delete records, apply bulk actions, and export CSV. The detail page connects an organization to its agents and wallet. Support can view the balance, while transaction history is restricted to Finance and Super Admin.”

### 1:40–2:10 — Agents and packages

**Show:** Open **Agents**. Filter by organization, direction, or SIP/web channel. Open an agent to show voice, language, phone, and call-transfer settings. Open **Packages & payments** and point out package prices, credits, status, and purchase history.

**Say (copy this):**

> “Staff can create and edit agents, filtering by organization, status, inbound or outbound direction, and SIP or web channel. Agent settings include voice, languages, phone number, and call transfer. Packages have an integer price, credit amount, and status; staff can manage packages and review purchase history.”

### 2:10–2:50 — Checkout, wallet, and finance

**Show:** If Stripe test mode is ready, start a checkout and show the Stripe-hosted test checkout or return to purchase history. Do not enter real card data. Show the organization wallet, then open **Finance** and point out per-call cost, revenue, profit/loss, filters, organization summaries, and CSV export.

**Say (copy this):**

> “Payments use a provider interface with Stripe Checkout in test mode. Gateway credentials are encrypted at rest and masked in the interface. Signed webhook events are verified and deduplicated before a purchase credits the wallet. The organization wallet uses integer paise and an append-only transaction ledger. Each call records cost and revenue; revenue is debited from the organization wallet. Finance can filter and export the per-call ledger and compare organization totals, profit or loss, and margin. Call profit is revenue minus cost.”

### 2:50–3:55 — Campaign workflow

**Show:** Open **Campaigns**. Upload the prepared fake CSV/XLSX, show the import result, then start the prepared campaign. Show progress counts and a few terminal contact statuses. Pause it while contacts remain pending, then resume; alternatively, use a prepared paused campaign to demonstrate resume. If contacts finish too quickly, show the controls and a completed report. Point to attempts, duration, and report export.

**Say (copy this):**

> “Campaigns import CSV or Excel contacts with names, context, and custom columns. The importer validates E.164 numbers, removes duplicates, and blocks numbers active in another campaign for the same organization. A database-queued job uses a fake dialer to simulate answered, declined, failed, and unanswered calls. Per-organization concurrency and one active campaign per agent are enforced. Progress shows pending, dialing, in-progress, ended, declined, unanswered, failed, and cancelled contacts, with attempts and duration. Staff can pause, resume, or stop a campaign, filter campaign history, and export a report. Answered calls update the finance ledger and wallet.”

### 3:55–4:25 — Monthly finance email

**Show:** In a terminal already open in `backend/`, run the command for a completed, unsent month. Keep SMTP credentials hidden. If Mailtrap Sandbox is configured, show the captured message there.

```bash
php artisan finance:dispatch-monthly-report --period=2026-11 --sync
```

**Say (copy this):**

> “The monthly finance report is manually dispatched; there is no automatic schedule. This command sends the selected completed month immediately and prints transport errors. It includes integer-paise totals and organization margins. The report period is recorded once to prevent accidental duplicate sends. For normal queued delivery, I omit the sync option and let the database queue worker send it.”

### 4:25–4:50 — Tests and seeded scale

**Show:** Show the test file names or a passing test run that you ran before recording. Show the seeder summary or README’s demo-data section.

**Say (copy this):**

> “The feature tests cover role authorization, Stripe webhook idempotency, finance totals, and campaign pause and stop behavior. The demo seeder creates 50 organizations, 200 agents, 20,000 fake call-ledger entries, matching wallet transaction data, and sample campaigns. Queries use eager loading and database indexes to keep larger lists practical.”

### 4:50–5:00 — Decisions and close

**Show:** Briefly show the README **Decisions** section.

**Say (copy this):**

> “My choices are integer paise, an append-only wallet ledger, API permissions, replaceable payments, and queued fake dialing. I deferred two-factor authentication. Thank you.”

## Recording checks

- Do not show real API keys, SMTP credentials, passwords, or personal customer data.
- The `--period` value must be a completed month that has not already been sent; a sent period is intentionally skipped.
- `--sync` sends immediately. Without it, the report waits for a running database queue worker.
- Do not claim a test passed unless you ran it and saw the passing result during preparation.
