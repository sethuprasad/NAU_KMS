-- key_types: lookup table (Standard, Master, Sub-Master, Spare, Duplicate).
CREATE TABLE IF NOT EXISTS key_types (
  id    UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  name  VARCHAR(100) UNIQUE NOT NULL
);
