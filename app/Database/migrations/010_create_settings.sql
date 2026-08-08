-- settings: kv_settings-style config (mail, schedules, cron marks).
CREATE TABLE IF NOT EXISTS settings (
  key         VARCHAR(150) PRIMARY KEY,
  value       TEXT,
  updated_at  TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_by  UUID REFERENCES app_users(id)
);
