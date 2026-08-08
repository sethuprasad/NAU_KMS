# Cron Setup — NAU Key Management System

Module 05 introduces four scheduled/background jobs. All of the HTTP-callable
ones are token-protected (`Auth::cronGuard()` — see `app/Helpers/Auth.php`):
they accept either the `X-Cron-Token` header matching `CRON_SECRET` from
`.env`, or a live System Administrator session (so a human can trigger them
manually from the app). Anything else gets a `401` and is logged server-side.

## 1. Generate a cron secret

```bash
openssl rand -hex 32
```

Put the result in `.env`:

```
CRON_SECRET=<paste the generated value here>
```

## 2. Crontab entries

Run these as the web server user (or a dedicated deploy user with read access
to the app directory and `.env`). Adjust `APP_URL` / paths for your
environment. `curl -fsS` fails loudly (non-zero exit) on HTTP errors so cron's
own failure emails/logging catch a broken deploy.

```cron
# ── NAU KMS: process the outbound email queue ──────────────────────────────
# Every 5 minutes. Safe to run from localhost without a token (see
# api/notifications/process_queue.php's CLI/localhost bypass), or use the
# token form if this box isn't the app server itself.
*/5 * * * * /usr/bin/php /var/www/nau-kms/api/notifications/process_queue.php >> /var/log/nau-kms/queue.log 2>&1

# ── NAU KMS: daily reminders (flip overdue, queue return/overdue reminders) ─
# Once daily, early morning.
15 6 * * * curl -fsS -H "X-Cron-Token: ${CRON_SECRET}" "https://kms.nau.edu/api/cron/reminders.php" >> /var/log/nau-kms/reminders.log 2>&1

# ── NAU KMS: weekly summary (Mondays) ───────────────────────────────────────
0 7 * * 1 curl -fsS -H "X-Cron-Token: ${CRON_SECRET}" "https://kms.nau.edu/api/cron/summaries.php?type=weekly" >> /var/log/nau-kms/summaries.log 2>&1

# ── NAU KMS: monthly summary (1st of the month) ─────────────────────────────
0 7 1 * * curl -fsS -H "X-Cron-Token: ${CRON_SECRET}" "https://kms.nau.edu/api/cron/summaries.php?type=monthly" >> /var/log/nau-kms/summaries.log 2>&1
```

If your cron environment doesn't expand `${CRON_SECRET}` from `.env`
automatically, hardcode the value directly in the crontab line instead (and
make sure the crontab file itself isn't world-readable).

## 3. What each job does

| Job | Endpoint | Frequency | Behavior |
|---|---|---|---|
| Queue processor | `api/notifications/process_queue.php` | Every 5 min | Sends up to 50 `queued` emails via SMTP; retries a failed send up to 3 attempts before marking `failed`. Never blocks or fails a user-facing action — this only ever processes what Modules 03/05 already queued. |
| Reminders | `api/cron/reminders.php` | Daily | (1) Flips `active` temporary assignments past `due_date` to `overdue`. (2) Queues a Return Reminder for assignments due within `return_reminder_days_before` days (Settings → Email). (3) Queues an Overdue Reminder for overdue assignments, at most once per `overdue_reminder_interval_days`. Idempotent — safe to re-run same-day. |
| Weekly summary | `api/cron/summaries.php?type=weekly` | Weekly | Queues one summary email per active System Admin/Key Admin: active/due-this-week/overdue/returned/lost counts. |
| Monthly summary | `api/cron/summaries.php?type=monthly` | Monthly | Queues one summary email per active System Admin/Key Admin: total/available/lost keys, most-borrowed rooms, assignments issued this month. |

## 4. Manual triggers (no crontab needed for testing)

Logged in as a System Administrator, these same endpoints can be called
directly from a browser or via `fetch`/`curl` with your session cookie —
`Auth::cronGuard()` accepts an authenticated System Admin session as an
alternative to the token:

- Notification History page → **Process Queue Now** button.
- `GET /api/cron/reminders.php`
- `GET /api/cron/summaries.php?type=weekly` or `?type=monthly`

## 5. Database hardening: making `audit_log` append-only

Module 05 §6: *"`audit_log` is append-only: no API route in this module (or
any module) supports editing or deleting a row."* That's enforced at the
application layer already (no `UPDATE`/`DELETE` code path touches
`audit_log` anywhere in the codebase). For defense in depth, revoke those
privileges at the database level too, once you know the actual role your
app's `DB_USER` connects as:

```sql
-- Run this once per environment, as a superuser/owner role, substituting
-- your real application DB role for kms_app:
REVOKE UPDATE, DELETE ON audit_log FROM kms_app;
```

This is intentionally **not** shipped as a numbered migration: migrations run
as the same `DB_USER` the app itself connects as, and a role can't usefully
revoke a privilege from itself in a way that survives (and some hosts don't
grant the app role permission to alter its own grants at all). Run it
manually as part of each environment's deployment checklist instead, or fold
it into whatever infrastructure-as-code / DBA runbook manages the database
role's grants.
