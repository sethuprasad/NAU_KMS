# Temporary Dev Auth — What's Here & How To Remove It

Per Module 00's instructions, the temporary development sign-in options
from the prototype are retained as-is (adapted to the new `app_users`
table and two-role model) until real Microsoft Entra ID SSO is configured.

## Files

| File | Status |
|---|---|
| `login.php` | SSO button, plus a dev-only block below it |
| `api/auth/dev_supabase_login.php` | Dev-only |
| `api/auth/dev_bypass_login.php` | Dev-only |
| `api/auth/sso_callback.php` | Production path — provisions nothing; unrecognized identities are sent to `pages/unauthorized.php` |
| `api/auth/logout.php`, `api/auth/heartbeat.php` | Shared by both paths |

## How it's isolated

- Every dev-only file/block is wrapped in:
  ```php
  // ================================
  // DEVELOPMENT ONLY - REMOVE BEFORE PRODUCTION
  // ================================
  ```
- Both dev endpoints check `APP_ENV === 'production'` themselves and 404 if
  so — even a bookmarked URL is inert once `.env` sets `APP_ENV=production`.
- `login.php` only shows the two dev buttons when `APP_ENV !== 'production'`,
  with a visible "Development mode" banner.
- Sessions created by either dev path carry `'dev_auth' => 'supabase'|'bypass'`
  in `$_SESSION['kms_user']`, and their audit log entries are prefixed
  `DEV-ONLY ...`.
- Neither dev path touches `AppUser.php` or `sso_callback.php`. The
  Supabase-auth path duplicates the tiny bit of provisioning logic it
  needs directly in `dev_supabase_login.php`.

## What each path provisions

- **Bypass / Admin** — creates (or reuses) a synthetic **System
  Administrator** account (`sso_subject = 'dev-bypass-admin'`).
- **Authenticate using Supabase** — looks up (or creates) a local
  `app_users` row by email, defaulting new accounts to **Key
  Administrator**. Requires a real user created in Supabase Auth
  (Dashboard → Authentication → Users → Add user) — this calls
  Supabase's own `/auth/v1/token` endpoint, unrelated to the `app_users` table.

Real SSO sign-ins never auto-provision an account (Module 00 §3 — access
is admin-provisioned only): an identity not already in `app_users` is
redirected to `pages/unauthorized.php` instead.

## To remove once Entra ID SSO is confirmed working

1. Delete `api/auth/dev_supabase_login.php`
2. Delete `api/auth/dev_bypass_login.php`
3. In `login.php`, delete the block between the two
   `DEVELOPMENT ONLY - REMOVE BEFORE PRODUCTION` markers (the
   `$devAuthEnabled` variable, the banner, and the two `<form>` blocks) —
   the SSO button and everything else stays as-is.
