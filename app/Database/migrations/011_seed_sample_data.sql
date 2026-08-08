-- Seed data per Module 00 §6 "Seed Data": sample buildings, key types,
-- settings, one sample System Administrator + one sample Key Administrator,
-- and a handful of sample rooms/keys for demo/testing.

INSERT INTO buildings (name, code) VALUES
  ('Facilities Services Building', 'FSB'),
  ('Science & Health Building',    'SHB'),
  ('Cline Library',                'LIB'),
  ('Adel Mathematics Building',    'AMB'),
  ('Gammage Administration Building', 'GAB')
ON CONFLICT (name) DO NOTHING;

INSERT INTO key_types (name) VALUES
  ('Standard'), ('Master'), ('Sub-Master'), ('Spare'), ('Duplicate')
ON CONFLICT (name) DO NOTHING;

INSERT INTO settings (key, value) VALUES
  ('mail_from_address',       'kms-noreply@nau.edu'),
  ('mail_from_name',          'NAU Key Management System'),
  ('pickup_hours',            'Mon–Fri, 8:00 AM – 4:30 PM'),
  ('default_due_days',        '90'),
  ('cron_reminders_last_run', NULL),
  ('app_version',             '2.0.0')
ON CONFLICT (key) DO NOTHING;

-- Sample staff accounts. sso_subject values below are placeholders for the
-- eventual Entra ID `oid` claim — until real SSO is wired up, sign in via
-- the temporary dev-only auth options on the login page (see DEV-AUTH-README.md).
INSERT INTO app_users (sso_subject, email, display_name, first_name, last_name, role) VALUES
  ('sample-sso-subject-admin', 'admin@nau.edu',    'Sam Administrator', 'Sam',  'Administrator', 'system_admin'),
  ('sample-sso-subject-keyadmin', 'keyadmin@nau.edu', 'Kim KeyAdmin',    'Kim',  'KeyAdmin',       'key_admin')
ON CONFLICT (email) DO NOTHING;

-- Sample rooms.
INSERT INTO rooms (building_id, floor, room_number, room_description, department, room_owner_name, room_owner_contact)
SELECT b.id, v.floor, v.room_number, v.room_description, v.department, v.room_owner_name, v.room_owner_contact
FROM (VALUES
  ('Facilities Services Building', '1', '101', 'Front Desk Office',    'Facilities & Operations', 'Pat Frontdesk', 'pat.frontdesk@nau.edu'),
  ('Facilities Services Building', '2', '210', 'Supply Storage',       'Facilities & Operations', 'Pat Frontdesk', 'pat.frontdesk@nau.edu'),
  ('Science & Health Building',    '3', '305', 'Chemistry Lab',        'Chemistry',               'Dr. Lee Chem',  'lee.chem@nau.edu'),
  ('Cline Library',                'G', 'G12', 'Archives Reading Room','Library Services',        'Jordan Archive','jordan.archive@nau.edu'),
  ('Adel Mathematics Building',    '1', '118', 'Tutoring Center',      'Mathematics',             'Robin Tutor',   'robin.tutor@nau.edu')
) AS v(building_name, floor, room_number, room_description, department, room_owner_name, room_owner_contact)
JOIN buildings b ON b.name = v.building_name
ON CONFLICT (building_id, room_number) DO NOTHING;

-- Sample keys.
INSERT INTO keys (key_number, description, building_id, room_id, key_type_id, status, storage_cabinet)
SELECT v.key_number, v.description, b.id, r.id, kt.id, v.status, v.storage_cabinet
FROM (VALUES
  ('FSB-101-STD-01', 'Front Desk Office standard key', 'Facilities Services Building', '101', 'Standard',   'available', 'Cabinet A-1'),
  ('FSB-MASTER-01',  'Facilities master key',          'Facilities Services Building', '101', 'Master',     'available', 'Cabinet A-1'),
  ('SHB-305-STD-01', 'Chemistry Lab standard key',      'Science & Health Building',    '305', 'Standard',   'available', 'Cabinet B-3'),
  ('LIB-G12-SPARE',  'Archives Reading Room spare key', 'Cline Library',                 'G12', 'Spare',      'available', 'Cabinet C-2'),
  ('AMB-118-STD-01', 'Tutoring Center standard key',    'Adel Mathematics Building',    '118', 'Standard',   'available', 'Cabinet A-4')
) AS v(key_number, description, building_name, room_number, key_type_name, status, storage_cabinet)
JOIN buildings b ON b.name = v.building_name
JOIN rooms r ON r.building_id = b.id AND r.room_number = v.room_number
JOIN key_types kt ON kt.name = v.key_type_name
ON CONFLICT (key_number) DO NOTHING;

-- Sample key holder for demo assignment history.
INSERT INTO key_holders (nau_id, name, email, phone, department, classification) VALUES
  ('ab1234', 'Alex Bobcat', 'alex.bobcat@nau.edu', '928-555-0100', 'Facilities & Operations', 'staff')
ON CONFLICT (nau_id) DO NOTHING;
