-- access_permissions: the GRANTED record. Created when a request_access_item
-- is approved; this is the entity the Access Card Module's reports, search,
-- and "Active Access Permissions" / "Temporary Access Expiring Soon" screens
-- (Requirement 1 §4/§5) query against. Kept separate from
-- request_access_items so extend/shorten/revoke actions (Requirement 1 §2)
-- update the live grant without disturbing the original request's history.
--
-- Reminder (per the requirement doc's own Important Business Rule): this
-- table tracks PERMISSION only — no physical card number, stock, or
-- lifecycle. Physical card issuance/replacement/return is a different
-- department's system, entirely out of scope here.
CREATE TABLE IF NOT EXISTS access_permissions (
  id                     UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  request_access_item_id UUID REFERENCES request_access_items(id),
  request_id             UUID NOT NULL REFERENCES requests(id),

  -- Resolved identity for the person holding this permission. Nullable
  -- key_holder_id per Recommendation §7.3 (linked when a directory match
  -- exists/is created at approval time); the plain columns are always
  -- populated so reports never depend on that resolution succeeding.
  key_holder_id          UUID REFERENCES key_holders(id),
  holder_name            VARCHAR(150) NOT NULL,
  holder_employee_id     VARCHAR(20)  NOT NULL,
  holder_email           VARCHAR(255) NOT NULL,
  holder_department      VARCHAR(150),

  permission_type_id     UUID REFERENCES access_permission_types(id),
  building_id            UUID REFERENCES buildings(id),
  room_id                UUID REFERENCES rooms(id),
  area_description       VARCHAR(255),

  is_permanent           BOOLEAN NOT NULL DEFAULT TRUE,
  start_date             DATE NOT NULL DEFAULT CURRENT_DATE,
  end_date               DATE,
  time_restriction_start TIME,
  time_restriction_end   TIME,
  weekday_mask           SMALLINT,

  status                 VARCHAR(20) NOT NULL DEFAULT 'active' CHECK (status IN ('active','expired','revoked')),

  granted_by             UUID REFERENCES app_users(id),
  granted_at             TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  revoked_by             UUID REFERENCES app_users(id),
  revoked_at             TIMESTAMPTZ,
  revoke_reason          VARCHAR(255),

  created_at             TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at             TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_access_permissions_status ON access_permissions(status);
CREATE INDEX IF NOT EXISTS idx_access_permissions_holder ON access_permissions(key_holder_id);
CREATE INDEX IF NOT EXISTS idx_access_permissions_building ON access_permissions(building_id);
CREATE INDEX IF NOT EXISTS idx_access_permissions_room ON access_permissions(room_id);
CREATE INDEX IF NOT EXISTS idx_access_permissions_end_date ON access_permissions(end_date);
CREATE INDEX IF NOT EXISTS idx_access_permissions_department ON access_permissions(holder_department);
CREATE INDEX IF NOT EXISTS idx_access_permissions_request ON access_permissions(request_id);
