-- app_users: staff accounts (System Administrator | Key Administrator).
-- Per Module 00 §6 — replaces the old users/roles/permissions tables.
-- sso_subject holds the Entra ID (Microsoft) "oid" claim once real SSO is
-- wired up; the temporary dev-only auth paths (dev_bypass_login.php,
-- dev_supabase_login.php) populate it with a synthetic value instead.
CREATE TABLE IF NOT EXISTS app_users (
  id            UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  sso_subject   VARCHAR(255) UNIQUE NOT NULL,
  email         VARCHAR(255) UNIQUE NOT NULL,
  display_name  VARCHAR(255) NOT NULL,
  first_name    VARCHAR(150),
  last_name     VARCHAR(150),
  role          VARCHAR(20) NOT NULL CHECK (role IN ('system_admin','key_admin')),
  is_active     BOOLEAN NOT NULL DEFAULT TRUE,
  last_login_at TIMESTAMPTZ,
  created_at    TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at    TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_app_users_role ON app_users(role);
CREATE INDEX IF NOT EXISTS idx_app_users_active ON app_users(is_active);
