-- Module 01 §4 requires these settings to exist for the Unauthorized page
-- (System Administrator contact info), the app shell (app name), and the
-- session timeout (surfaced read-only on the Settings > General tab).
-- Added as its own migration rather than editing 011 because migrate.php
-- re-runs every *.sql file on each invocation and 011 may already have
-- executed in this environment; ON CONFLICT DO NOTHING keeps this idempotent.
INSERT INTO settings (key, value) VALUES
  ('app_name',                 'NAU Key Management System'),
  ('sysadmin_contact_name',    'Sam Administrator'),
  ('sysadmin_contact_email',   'admin@nau.edu'),
  ('session_timeout_minutes',  '60')
ON CONFLICT (key) DO NOTHING;
