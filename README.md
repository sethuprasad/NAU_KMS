# NAU Key Management System (KMS) — Version 2

A department-scoped key inventory and issuance system. Front Desk staff
manage rooms, keys, key holders, and assignments directly — there is no
self-service portal and no multi-step approval workflow.

## Stack

PHP 8.2+, PDO/PostgreSQL (Supabase-hosted), PHPMailer, PhpSpreadsheet,
mpdf, league/csv, Bootstrap-flavored custom CSS, vanilla JS. Authentication
is Microsoft Entra ID (Azure AD) SSO; Supabase is used only for that
authentication layer, never for application data.

**Architecture:** `Browser → JWT/session → PHP → Verify → Authorize → PDO → PostgreSQL`.
PDO (`App\Database\DB`) is the only data-access layer for every CRUD, join,
transaction, and report in the app.

## Roles

Exactly two: **System Administrator** (full access, including User
Management and Settings) and **Key Administrator** (everything except
those two admin pages). Access is provisioned by a System Administrator —
there is no self-registration.

## Getting started

```bash
composer install
cp .env.example .env      # fill in DB_*, ENTRA_*, MAIL_* (and SUPABASE_* if using the dev login below)
php app/Database/migrate.php   # creates all 12 tables + seed data
php -S localhost:8000
```

Then visit `http://localhost:8000/login.php`.

### Signing in before Entra ID SSO is configured

Two **temporary, development-only** sign-in options appear on the login
page whenever `APP_ENV` is not `production` — see `DEV-AUTH-README.md` for
details and removal instructions:

- **Bypass / Admin** — one click, no credentials, signs you in as a
  synthetic System Administrator.
- **Authenticate using Supabase** — email/password against a Supabase Auth
  (GoTrue) project, for exercising the Key Administrator role.

The seed data also ships two sample accounts (`admin@nau.edu` /
`system_admin`, `keyadmin@nau.edu` / `key_admin`) that either dev path (or
real SSO, once wired up) will match by email.

## Directory structure

```
/app
  /Config        config.php — env, session, error handling
  /Database      DB.php (PDO singleton), migrate.php, /migrations
  /Models        AppUser, Building, KeyType, Room, KeyHolder, Key,
                 KeyAssignment, AuditLog, Setting, NotificationLog
  /Mail          Mailer.php, /templates (key_issued, key_returned,
                 key_lost, overdue_reminder, daily_summary)
  /Helpers       Auth, Csrf, Sanitize, Paginator, ReportExport, FileUpload,
                 RateLimit
/api
  /auth          sso_callback, logout, heartbeat, dev_bypass_login*,
                 dev_supabase_login*  (*temporary, see DEV-AUTH-README.md)
  /users         System Administrator only
  /rooms         index, detail, import (CSV)
  /keys          index, detail, stats, export (CSV/Excel), import (CSV)
  /holders       key holder directory
  /assignments   index, issue, return, renew, lost, damaged
  /search        global search across keys/rooms/buildings/holders/assignments
  /reports       inventory, assignments, audit, rooms, buildings (CSV/Excel/PDF)
  /notifications process_queue (cron), test_send
  /settings      app settings + buildings/key_types lookups, health
  /archive       restore (rooms/keys/holders)
/pages           one server-rendered page per nav item, plus unauthorized.php
/partials        head, topbar, sidebar, footer (shared shell)
/assets          css/kms.css (design system), js/app.js + api.js (shared chrome)
```

## Database

Twelve tables — see `app/Database/migrations/`. No `permissions`,
`approval_steps`, `key_requests`, or `request_items` tables; a key
assignment record *is* the request. Rooms, keys, and key holders use a
uniform soft-delete (`is_archived`) pattern instead of hard deletes —
restore them via `POST /api/archive/restore.php`.

## Optional exports

Excel (`.xlsx`) and PDF exports depend on `phpoffice/phpspreadsheet` and
`mpdf/mpdf` respectively (both declared in `composer.json`). If those
packages aren't installed, the corresponding export button returns a
clear "run composer install" message instead of failing — CSV export
(via `league/csv`, always available) works regardless.

## Reference

See `00-Overview-and-Roadmap.md` for the full functional specification
this build follows, including the retained/removed/new feature lists and
the original module-by-module roadmap.
