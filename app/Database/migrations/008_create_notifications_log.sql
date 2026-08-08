-- notifications_log: outbound email log/queue (Module 00 §6).
CREATE TABLE IF NOT EXISTS notifications_log (
  id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  event_type      VARCHAR(50) NOT NULL,
  recipient_email VARCHAR(255) NOT NULL,
  subject         VARCHAR(300) NOT NULL,
  body_html       TEXT NOT NULL,
  reference_id    UUID,
  status          VARCHAR(20) NOT NULL DEFAULT 'queued' CHECK (status IN ('queued','sent','failed')),
  attempts        INT NOT NULL DEFAULT 0,
  sent_at         TIMESTAMPTZ,
  created_at      TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_notifications_status ON notifications_log(status);
