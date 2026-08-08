-- rooms: FK buildings. Room "owner" fields are descriptive contact info
-- only (Module 00 §3 — no longer a workflow/approval actor).
CREATE TABLE IF NOT EXISTS rooms (
  id                 UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  building_id        UUID REFERENCES buildings(id),
  floor              VARCHAR(20),
  room_number        VARCHAR(50) NOT NULL,
  room_description   VARCHAR(255),
  department         VARCHAR(150),
  room_owner_name    VARCHAR(150),
  room_owner_contact VARCHAR(150),
  notes              TEXT,
  is_archived        BOOLEAN NOT NULL DEFAULT FALSE,
  archived_at        TIMESTAMPTZ,
  created_at         TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at         TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  UNIQUE (building_id, room_number)
);

CREATE INDEX IF NOT EXISTS idx_rooms_building ON rooms(building_id);
CREATE INDEX IF NOT EXISTS idx_rooms_archived ON rooms(is_archived);
