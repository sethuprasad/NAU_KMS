-- Module 05 §2/§3/§6: Reminder Schedule settings section — how many days
-- before due_date a Return Reminder queues, and the minimum interval (days)
-- between repeat Overdue Reminders for the same assignment (avoid daily spam).
-- Also adds pickup_location, distinct from the existing pickup_hours, for
-- the Key Ready for Pickup email (§9).
INSERT INTO settings (key, value) VALUES
  ('return_reminder_days_before',   '3'),
  ('overdue_reminder_interval_days', '3'),
  ('pickup_location',               'Facilities & Operations Front Desk')
ON CONFLICT (key) DO NOTHING;
