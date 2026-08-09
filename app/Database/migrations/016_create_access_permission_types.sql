-- access_permission_types: lookup table for the kinds of access an Access
-- Card request line item can ask for (Requirement 1 §1). Modeled after the
-- existing key_types lookup table for consistency.
CREATE TABLE IF NOT EXISTS access_permission_types (
  id          UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  name        VARCHAR(100) UNIQUE NOT NULL,
  description VARCHAR(255),
  is_active   BOOLEAN NOT NULL DEFAULT TRUE,
  sort_order  INT NOT NULL DEFAULT 0,
  created_at  TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_access_permission_types_active ON access_permission_types(is_active);
