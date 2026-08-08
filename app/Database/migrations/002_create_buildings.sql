-- buildings: lookup table.
CREATE TABLE IF NOT EXISTS buildings (
  id    UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  name  VARCHAR(150) UNIQUE NOT NULL,
  code  VARCHAR(20)
);
