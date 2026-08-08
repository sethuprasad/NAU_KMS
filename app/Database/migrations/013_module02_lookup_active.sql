-- Module 02 §6: "Building and key-type lookups cannot be deleted if in use
-- by any room/key; they can only be deactivated." Adds the is_active flag
-- these two lookup tables were missing. Additive/idempotent — safe to run
-- even if 002/003 already executed in this environment.
ALTER TABLE buildings  ADD COLUMN IF NOT EXISTS is_active BOOLEAN NOT NULL DEFAULT TRUE;
ALTER TABLE key_types   ADD COLUMN IF NOT EXISTS is_active BOOLEAN NOT NULL DEFAULT TRUE;

CREATE INDEX IF NOT EXISTS idx_buildings_active  ON buildings(is_active);
CREATE INDEX IF NOT EXISTS idx_key_types_active  ON key_types(is_active);
