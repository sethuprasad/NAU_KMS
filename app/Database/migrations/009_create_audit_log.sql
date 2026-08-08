-- audit_log: immutable action trail (kept lightweight per Module 00 §2).
CREATE TABLE IF NOT EXISTS audit_log (
  id          UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  user_id     UUID REFERENCES app_users(id),
  user_email  VARCHAR(255),
  action      VARCHAR(50) NOT NULL,
  module      VARCHAR(50) NOT NULL,
  record_id   UUID,
  old_value   JSONB,
  new_value   JSONB,
  description TEXT,
  ip_address  VARCHAR(45),
  user_agent  VARCHAR(500),
  created_at  TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_audit_log_module ON audit_log(module);
CREATE INDEX IF NOT EXISTS idx_audit_log_user ON audit_log(user_id);
CREATE INDEX IF NOT EXISTS idx_audit_log_created ON audit_log(created_at);
