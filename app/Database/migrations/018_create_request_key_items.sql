-- request_key_items: physical-key line items on a request. On final admin
-- approval, each row here becomes exactly one normal key_assignments row
-- via the EXISTING App\Models\KeyAssignment::issue() — this table never
-- duplicates issuance/allocation logic, it only records what was asked
-- for and (once fulfilled) which key/assignment it turned into.
CREATE TABLE IF NOT EXISTS request_key_items (
  id                UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  request_id        UUID NOT NULL REFERENCES requests(id) ON DELETE CASCADE,

  building_id       UUID REFERENCES buildings(id),
  room_id           UUID REFERENCES rooms(id),
  key_type_id       UUID REFERENCES key_types(id),

  duration_type     VARCHAR(10) NOT NULL DEFAULT 'permanent' CHECK (duration_type IN ('permanent','temporary')),
  start_date        DATE,
  end_date          DATE,

  status            VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (status IN (
                       'pending','approved','rejected','allocated','issued','cancelled'
                     )),

  -- Populated once Step 6 (Inventory Allocation) reserves a specific key
  -- and Step 8 (Issue Process) creates the real assignment.
  allocated_key_id  UUID REFERENCES keys(id),
  assignment_id     UUID REFERENCES key_assignments(id),

  notes             TEXT,
  created_at        TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at        TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_request_key_items_request ON request_key_items(request_id);
CREATE INDEX IF NOT EXISTS idx_request_key_items_status ON request_key_items(status);
CREATE INDEX IF NOT EXISTS idx_request_key_items_building ON request_key_items(building_id);
CREATE INDEX IF NOT EXISTS idx_request_key_items_room ON request_key_items(room_id);
