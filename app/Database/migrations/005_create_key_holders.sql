-- key_holders: lightweight directory (students/faculty/staff) decoupled
-- from app_users — Module 00 §4. These people never log in.
CREATE TABLE IF NOT EXISTS key_holders (
  id             UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  nau_id         VARCHAR(20) UNIQUE NOT NULL,
  name           VARCHAR(150) NOT NULL,
  email          VARCHAR(255),
  phone          VARCHAR(50),
  department     VARCHAR(150),
  classification VARCHAR(20) NOT NULL CHECK (classification IN ('student','faculty','staff')),
  is_archived    BOOLEAN NOT NULL DEFAULT FALSE,
  created_at     TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at     TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_key_holders_archived ON key_holders(is_archived);
CREATE INDEX IF NOT EXISTS idx_key_holders_classification ON key_holders(classification);
