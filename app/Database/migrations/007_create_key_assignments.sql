-- key_assignments: the issue/return/renew/lost/damaged history. Assignment
-- *is* the record now — no request/ticket/approval concept (Module 00 §3).
CREATE TABLE IF NOT EXISTS key_assignments (
  id               UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  key_id           UUID NOT NULL REFERENCES keys(id),
  key_holder_id    UUID NOT NULL REFERENCES key_holders(id),
  assignment_type  VARCHAR(20) NOT NULL CHECK (assignment_type IN ('permanent','temporary')),
  status           VARCHAR(20) NOT NULL DEFAULT 'active'
                       CHECK (status IN ('active','returned','overdue','lost','damaged')),
  issued_by        UUID REFERENCES app_users(id),
  issued_at        TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  due_date         DATE,
  renewed_count    INT NOT NULL DEFAULT 0,
  returned_at      TIMESTAMPTZ,
  received_by      UUID REFERENCES app_users(id),
  condition_out    VARCHAR(100),
  condition_in     VARCHAR(100),
  notes            TEXT,
  created_at       TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at       TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_assignments_key ON key_assignments(key_id);
CREATE INDEX IF NOT EXISTS idx_assignments_holder ON key_assignments(key_holder_id);
CREATE INDEX IF NOT EXISTS idx_assignments_status ON key_assignments(status);
CREATE INDEX IF NOT EXISTS idx_assignments_due_date ON key_assignments(due_date);
