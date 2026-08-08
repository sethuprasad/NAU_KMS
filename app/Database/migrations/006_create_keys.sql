-- keys: one row per physical key (no qty_owned/qty_available model —
-- replaced by an explicit current_holder_id per Module 00 §6).
CREATE TABLE IF NOT EXISTS keys (
  id                 UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  key_number         VARCHAR(100) UNIQUE NOT NULL,
  barcode_value      VARCHAR(150) UNIQUE,
  description        VARCHAR(255),
  building_id        UUID REFERENCES buildings(id),
  room_id            UUID REFERENCES rooms(id),
  key_type_id        UUID REFERENCES key_types(id),
  status             VARCHAR(20) NOT NULL DEFAULT 'available'
                        CHECK (status IN ('available','assigned','lost','damaged','retired')),
  current_holder_id  UUID REFERENCES key_holders(id),
  storage_cabinet    VARCHAR(100),
  notes              TEXT,
  is_archived        BOOLEAN NOT NULL DEFAULT FALSE,
  archived_at        TIMESTAMPTZ,
  created_at         TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at         TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_keys_building ON keys(building_id);
CREATE INDEX IF NOT EXISTS idx_keys_room ON keys(room_id);
CREATE INDEX IF NOT EXISTS idx_keys_type ON keys(key_type_id);
CREATE INDEX IF NOT EXISTS idx_keys_status ON keys(status);
CREATE INDEX IF NOT EXISTS idx_keys_holder ON keys(current_holder_id);
CREATE INDEX IF NOT EXISTS idx_keys_archived ON keys(is_archived);
