-- request_approvals: append-only workflow step log (Requirement 1 §3 /
-- Requirement 3 Steps 3-5). This is the WORKFLOW-SPECIFIC narrative shown
-- on a request's detail timeline (who approved/rejected/modified/
-- overrode, and why). It complements — does not replace — the existing
-- generic audit_log table, which every action here also writes to (via
-- App\Models\AuditLog::record('...', 'requests', ...)) so the existing
-- system-wide Audit Trail page keeps working unmodified.
CREATE TABLE IF NOT EXISTS request_approvals (
  id            UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  request_id    UUID NOT NULL REFERENCES requests(id) ON DELETE CASCADE,

  step          VARCHAR(20) NOT NULL CHECK (step IN ('supervisor','admin','override')),

  -- actor_user_id is NULL for a supervisor acting via a signed emailed
  -- link without logging in — actor_email is always populated so the
  -- timeline still shows who acted.
  actor_user_id UUID REFERENCES app_users(id),
  actor_email   VARCHAR(255) NOT NULL,
  actor_role    VARCHAR(20), -- 'supervisor' | 'system_admin' | 'key_admin' — snapshotted at time of action

  action        VARCHAR(20) NOT NULL CHECK (action IN (
                   'approved','rejected','modified','more_info_requested',
                   'access_added','access_removed','extended','shortened',
                   'revoked','split','override'
                 )),

  comments      TEXT,

  created_at    TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_request_approvals_request ON request_approvals(request_id);
CREATE INDEX IF NOT EXISTS idx_request_approvals_step ON request_approvals(step);
CREATE INDEX IF NOT EXISTS idx_request_approvals_created ON request_approvals(created_at);

-- request_approval_tokens: single-use, expiring, HMAC-signed tokens that
-- let a Supervisor approve/reject/request-more-info from an emailed link
-- without a login session. Never store the raw token — only its hash —
-- so a leaked database dump can't be replayed.
CREATE TABLE IF NOT EXISTS request_approval_tokens (
  id           UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  request_id   UUID NOT NULL REFERENCES requests(id) ON DELETE CASCADE,
  token_hash   VARCHAR(128) NOT NULL UNIQUE,
  purpose      VARCHAR(20) NOT NULL DEFAULT 'supervisor' CHECK (purpose IN ('supervisor','admin')),
  expires_at   TIMESTAMPTZ NOT NULL,
  used_at      TIMESTAMPTZ,
  created_at   TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_request_approval_tokens_request ON request_approval_tokens(request_id);
CREATE INDEX IF NOT EXISTS idx_request_approval_tokens_expires ON request_approval_tokens(expires_at);
