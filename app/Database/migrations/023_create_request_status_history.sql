-- request_status_history: lightweight status-change log used to render
-- the Public Portal's "Request Status" timeline (Requirement 2 Page 2)
-- WITHOUT exposing internal actor identities — only a role label and an
-- optional public-safe note are ever selected for that page. Internal
-- staff use request_approvals (021) + audit_log for the full detail.
CREATE TABLE IF NOT EXISTS request_status_history (
  id           UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  request_id   UUID NOT NULL REFERENCES requests(id) ON DELETE CASCADE,
  from_status  VARCHAR(30),
  to_status    VARCHAR(30) NOT NULL,
  changed_by_role VARCHAR(20), -- 'requester' | 'supervisor' | 'system_admin' | 'key_admin' | 'system'
  note         VARCHAR(500),   -- public-safe only; never put internal comments here
  created_at   TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_request_status_history_request ON request_status_history(request_id);
