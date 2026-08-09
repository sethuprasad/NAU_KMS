-- request_access_items: the "ask" — one row per access permission
-- requested on an Access Card request (Requirement 1 §1, the
-- "Building A -> Lab 101, Lab 102 / Building B -> Office 210" example).
-- This is distinct from access_permissions (020), which is the GRANTED
-- record created once an item here is approved — keeping ask vs. grant
-- separate means modifying/extending/revoking a live permission never
-- rewrites the original request history.
CREATE TABLE IF NOT EXISTS request_access_items (
  id                     UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  request_id             UUID NOT NULL REFERENCES requests(id) ON DELETE CASCADE,

  permission_type_id     UUID REFERENCES access_permission_types(id),
  building_id            UUID REFERENCES buildings(id),
  room_id                UUID REFERENCES rooms(id),
  area_description       VARCHAR(255), -- free-text fallback (e.g. "Restricted Area - Server Room") when no room row applies

  is_permanent           BOOLEAN NOT NULL DEFAULT TRUE,
  start_date             DATE,
  end_date               DATE,

  -- Time-of-day restriction (optional, Requirement 1 §1)
  time_restriction_start TIME,
  time_restriction_end   TIME,

  -- Weekday restriction (optional) — bitmask, bit 0 = Sunday ... bit 6 = Saturday
  weekday_mask           SMALLINT,

  status                 VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (status IN (
                            'pending','approved','rejected','modified','revoked'
                          )),

  -- Administrators can grant additional / remove requested areas (Step 5)
  -- before final approval — this column is set when an item was added by
  -- an admin rather than the original requester.
  added_by_admin         BOOLEAN NOT NULL DEFAULT FALSE,

  notes                  TEXT,
  created_at             TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at             TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_request_access_items_request ON request_access_items(request_id);
CREATE INDEX IF NOT EXISTS idx_request_access_items_status ON request_access_items(status);
CREATE INDEX IF NOT EXISTS idx_request_access_items_building ON request_access_items(building_id);
CREATE INDEX IF NOT EXISTS idx_request_access_items_room ON request_access_items(room_id);
CREATE INDEX IF NOT EXISTS idx_request_access_items_type ON request_access_items(permission_type_id);
