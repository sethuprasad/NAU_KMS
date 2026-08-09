-- Access Card Module / Approval Workflow — Phase 0 (schema foundation).
--
-- Adds the 'supervisor' role to app_users. Supervisors are real accounts
-- (they can log in to see their approval queue, in addition to acting via
-- a signed emailed link — see request_approvals below) but are otherwise
-- scoped to nothing else in the app: no Inventory, no Users, no Settings.
--
-- Postgres has no "ALTER CHECK" — the existing named constraint must be
-- dropped and recreated. This is additive/backward-compatible: every
-- existing row (system_admin | key_admin) still satisfies the new,
-- wider check, so no data migration is required.
DO $$
BEGIN
  IF EXISTS (
    SELECT 1 FROM pg_constraint WHERE conname = 'app_users_role_check'
  ) THEN
    ALTER TABLE app_users DROP CONSTRAINT app_users_role_check;
  END IF;

  ALTER TABLE app_users
    ADD CONSTRAINT app_users_role_check
    CHECK (role IN ('system_admin', 'key_admin', 'supervisor'));
END $$;
