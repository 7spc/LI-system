-- Synthetic ACL contract only. Run inside a disposable li_test transaction
-- that is always rolled back. Never use for deployment or persistent roles.
DO $guard$
BEGIN
    IF current_database() <> 'li_test' THEN
        RAISE EXCEPTION 'Synthetic recovery role fixture requires li_test';
    END IF;
END;
$guard$;

CREATE ROLE li_test_recovery_intake NOLOGIN NOINHERIT NOSUPERUSER NOBYPASSRLS NOCREATEROLE NOCREATEDB NOREPLICATION;
CREATE ROLE li_test_recovery_worker NOLOGIN NOINHERIT NOSUPERUSER NOBYPASSRLS NOCREATEROLE NOCREATEDB NOREPLICATION;
CREATE ROLE li_test_recovery_redeem NOLOGIN NOINHERIT NOSUPERUSER NOBYPASSRLS NOCREATEROLE NOCREATEDB NOREPLICATION;

GRANT USAGE ON SCHEMA public TO li_test_recovery_intake, li_test_recovery_worker, li_test_recovery_redeem;

-- Intake can append a fresh request but cannot inspect any account or queue.
GRANT INSERT (id, encrypted_payload, created_at, expires_at)
ON public.scoped_recovery_requests TO li_test_recovery_intake;

-- Worker can read and advance delivery state, not insert requests or
-- change account credentials. Token issuance is a trusted capability.
GRANT SELECT, DELETE ON public.scoped_recovery_requests TO li_test_recovery_worker;
GRANT UPDATE (phase, encrypted_payload, available_at, attempts, lease_id, lease_until)
ON public.scoped_recovery_requests TO li_test_recovery_worker;
GRANT SELECT, INSERT, DELETE ON public.scoped_recovery_tokens TO li_test_recovery_worker;
GRANT SELECT (id, email, email_verified_at, status, security_version, recovery_generation)
ON public.users TO li_test_recovery_worker;
GRANT SELECT (user_id, role_key, revoked_at)
ON public.platform_role_assignments TO li_test_recovery_worker;
GRANT INSERT ON public.audit_events TO li_test_recovery_worker;

-- Redeemer can consume a token and revoke sessions, but cannot issue
-- tokens, inspect queued mail, or change confirmed MFA/administrative state.
GRANT SELECT, DELETE ON public.scoped_recovery_tokens TO li_test_recovery_redeem;
GRANT SELECT (id, email, email_verified_at, status, security_version, recovery_generation)
ON public.users TO li_test_recovery_redeem;
GRANT UPDATE (password, security_version, remember_token, mfa_pending_secret, updated_at)
ON public.users TO li_test_recovery_redeem;
GRANT SELECT (user_id, role_key, revoked_at)
ON public.platform_role_assignments TO li_test_recovery_redeem;
GRANT SELECT (user_id), DELETE ON public.sessions TO li_test_recovery_redeem;
GRANT INSERT ON public.audit_events TO li_test_recovery_redeem;

-- Deliberately no user UPDATE for worker row locks and no token UPDATE for
-- redeem row locks. Existing ORM cannot run unchanged under this contract.
-- A reviewed narrow transaction boundary must precede any service wiring.
