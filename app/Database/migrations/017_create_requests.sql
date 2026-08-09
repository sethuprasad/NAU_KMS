-- requests: header row for a Public Request Portal submission (Requirement
-- 2 Page 1 / Requirement 3). One request may ask for a physical key, an
-- access card, or both (request_type) — the actual line items live in
-- request_key_items / request_access_items (see 018, 019).
--
-- This is deliberately a NEW table rather than a repurposed
-- key_assignments row: key_assignments has no pre-issuance states
-- (submitted/pending_supervisor/etc.) and represents exactly one physical
-- key transaction, whereas a request can carry multiple key and/or access
-- line items and must exist before anything is ever issued/granted.
CREATE TABLE IF NOT EXISTS requests (
  id                      UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  request_number          VARCHAR(30) UNIQUE NOT NULL, -- e.g. REQ-2026-000123, assigned by App\Models\Request::create()

  request_type            VARCHAR(10) NOT NULL CHECK (request_type IN ('key','card','both')),

  status                  VARCHAR(30) NOT NULL DEFAULT 'submitted' CHECK (status IN (
                             'submitted',
                             'pending_supervisor',
                             'supervisor_approved',
                             'rejected',
                             'pending_admin',
                             'more_info_requested',
                             'approved',
                             'key_ready',
                             'card_ready',
                             'completed',
                             'closed'
                           )),

  -- Requester Information (Requirement 2 Page 1) — captured as plain
  -- columns, not linked to app_users (the requester never logs in).
  requester_name          VARCHAR(150) NOT NULL,
  requester_employee_id   VARCHAR(20)  NOT NULL,
  requester_email         VARCHAR(255) NOT NULL,
  requester_phone         VARCHAR(50),
  requester_department    VARCHAR(150),
  requester_job_title     VARCHAR(150),

  -- Reporting Information
  supervisor_name         VARCHAR(150) NOT NULL,
  supervisor_email        VARCHAR(255) NOT NULL,

  -- Request Information (shared across key/card line items)
  reason                  VARCHAR(255),
  business_justification  TEXT,
  required_start_date     DATE,
  required_end_date       DATE,
  duration_type           VARCHAR(10) NOT NULL DEFAULT 'permanent' CHECK (duration_type IN ('permanent','temporary')),
  urgency                 VARCHAR(10) NOT NULL DEFAULT 'normal' CHECK (urgency IN ('low','normal','high','emergency')),

  -- Requester acknowledgement
  agreement_accepted      BOOLEAN NOT NULL DEFAULT FALSE,
  agreement_signature     VARCHAR(255), -- optional typed/placeholder digital signature
  submitted_at            TIMESTAMPTZ NOT NULL DEFAULT NOW(),

  -- Optional linkage once an admin resolves the requester to an existing
  -- directory record at approval time (Recommendation §7.3 in the plan) —
  -- nullable, populated only when a match is made/created.
  key_holder_id           UUID REFERENCES key_holders(id),

  -- Set when the workflow finishes allocating (Step 6/8 of Requirement 3)
  assigned_key_admin_id   UUID REFERENCES app_users(id),

  created_at              TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at              TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_requests_status ON requests(status);
CREATE INDEX IF NOT EXISTS idx_requests_type ON requests(request_type);
CREATE INDEX IF NOT EXISTS idx_requests_requester_email ON requests(requester_email);
CREATE INDEX IF NOT EXISTS idx_requests_supervisor_email ON requests(supervisor_email);
CREATE INDEX IF NOT EXISTS idx_requests_department ON requests(requester_department);
CREATE INDEX IF NOT EXISTS idx_requests_submitted_at ON requests(submitted_at);
CREATE INDEX IF NOT EXISTS idx_requests_number ON requests(request_number);
