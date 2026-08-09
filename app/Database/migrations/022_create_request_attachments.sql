-- request_attachments: files uploaded on the Public Request Portal
-- (Requirement 2 Page 1 "Attachments"). Storage/validation reuses the
-- existing App\Helpers\FileUpload helper and its allowlist/size limits —
-- this table only records what was stored and where.
CREATE TABLE IF NOT EXISTS request_attachments (
  id             UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  request_id     UUID NOT NULL REFERENCES requests(id) ON DELETE CASCADE,
  file_path      VARCHAR(500) NOT NULL,
  original_name  VARCHAR(255) NOT NULL,
  mime_type      VARCHAR(150),
  size_bytes     INT,
  uploaded_at    TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_request_attachments_request ON request_attachments(request_id);
