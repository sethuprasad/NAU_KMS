-- Seed the six access permission types named explicitly in Requirement 1
-- §1. ON CONFLICT DO NOTHING so this migration is safe to re-run and
-- won't clobber an admin's later edits (name is UNIQUE).
INSERT INTO access_permission_types (name, description, sort_order) VALUES
  ('Building',         'General building access',                 10),
  ('Lab',              'Laboratory / research space access',      20),
  ('Office',           'Office space access',                      30),
  ('Storage Room',     'Storage room access',                      40),
  ('Restricted Area',  'Restricted / high-security area access',   50),
  ('Equipment Room',   'Equipment / mechanical room access',       60)
ON CONFLICT (name) DO NOTHING;
