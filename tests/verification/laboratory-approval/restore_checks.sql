-- Only the empty-target synthetic logical restore rehearsal invokes this.
DO $$
BEGIN
    IF current_database() <> 'li_pilot_restored_test' OR current_user <> 'fixture_admin' THEN
        RAISE EXCEPTION 'Not the isolated restore database';
    END IF;
    IF (SELECT count(*) FROM lab_registration.manager_activation_receipts) <> 2
       OR NOT EXISTS (SELECT 1 FROM lab_registration.manager_activation_receipts
                   WHERE activation_path = 'new' AND tier = 'gold' AND term = 'yearly')
       OR NOT EXISTS (SELECT 1 FROM lab_registration.manager_activation_receipts
                   WHERE activation_path = 'existing' AND tier = 'silver' AND term = 'monthly')
       OR (SELECT count(DISTINCT manager_id) FROM lab_registration.manager_activation_receipts) <> 1
       OR (SELECT count(*) FROM audit_events WHERE event IN
                ('registration.manager_setup.activated', 'registration.manager_setup.existing_activated')) <> 2
    THEN
        RAISE EXCEPTION 'Populated activation or audit evidence not recovered';
    END IF;

    IF EXISTS (SELECT 1 FROM sessions) OR EXISTS (SELECT 1 FROM cache) OR EXISTS (SELECT 1 FROM cache_locks)
       OR EXISTS (SELECT 1 FROM password_reset_tokens) THEN
        RAISE EXCEPTION 'Transient session or cache rows were restored';
    END IF;

    BEGIN
        UPDATE lab_registration.manager_activation_receipts SET started_at = clock_timestamp();
        RAISE EXCEPTION 'The recovered activation ledger was mutable';
    EXCEPTION WHEN check_violation THEN
        NULL;
    END;
END $$;

BEGIN;
SET LOCAL ROLE li_app;
DO $$
BEGIN
    IF NOT row_security_active('public.organizations') OR NOT row_security_active('public.organization_memberships')
       OR EXISTS (SELECT 1 FROM organizations) OR EXISTS (SELECT 1 FROM organization_memberships)
       OR has_schema_privilege(current_user, 'lab_registration', 'USAGE')
    THEN
        RAISE EXCEPTION 'Restored runtime scope or grant differs from the default-deny program';
    END IF;
END $$;
ROLLBACK;

-- Start a new synthetic sign-in generation only in the empty-target restore.
UPDATE web_login_mode_state SET mode = 'separated', epoch = epoch + 1 WHERE id = 1 AND mode = 'legacy';
