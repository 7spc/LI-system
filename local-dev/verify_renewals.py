"""Disposable --verify owner only. No HTTP clock control or change to system/MFA time."""
from concurrent.futures import ThreadPoolExecutor
import time


def verify_runner(cmd, pg_cli, penv, folder, script, env):
    def sql(source, capture=False):
        return cmd(*pg_cli, '-d', 'li_browser_pilot_test', env=penv, text=source, capture=capture)

    sql("""
        DO $$
        BEGIN
            IF current_database() <> 'li_browser_pilot_test' OR current_user <> 'fixture_admin'
            OR has_table_privilege('li_app','lab_registration.laboratory_renewals','SELECT,INSERT,UPDATE,DELETE')
            OR has_function_privilege('li_app','lab_registration.subscription_state(character)','EXECUTE')
            OR has_function_privilege('li_app','lab_registration.subscription_now()','EXECUTE')
            OR lab_registration.term_end('2024-01-31 23:55+03','monthly') <> '2024-02-29 23:55+03'::timestamptz
            OR lab_registration.term_end('2024-02-29 08:30+03','yearly') <> '2025-02-28 08:30+03'::timestamptz
            OR lab_registration.term_end('2026-01-30 22:00+00','monthly') <> '2026-02-28 01:00+03'::timestamptz
            THEN RAISE EXCEPTION 'Unexpected grants or calendar calculation'; END IF;
        END $$;
    """)
    print('PASS calendar month, leap year, Baghdad midnight and private renewal ledger', flush=True)

    def advance():
        for milestone, interval in [('soon', '-7 days'), ('end', '0 days'), ('late', '2 days')]:
            while not (folder / milestone).exists():
                if (folder / 'finished').exists():
                    return
                time.sleep(.08)
            # Derive each boundary from the existing receipt, without updating it.
            sql(f"""
                CREATE OR REPLACE FUNCTION lab_registration.subscription_now() RETURNS timestamptz
                LANGUAGE sql VOLATILE SET search_path = pg_catalog AS $$
                    SELECT lab_registration.term_end(started_at,term) + interval '{interval}'
                    FROM lab_registration.manager_activation_receipts
                $$;
            """)
            (folder / (milestone + '-ready')).touch()

    with ThreadPoolExecutor(max_workers=2) as workers:
        clock = workers.submit(advance)
        try:
            cmd('node', str(script), env=dict(env, LI_VERIFY_BOUNDARIES=str(folder)))
        finally:
            (folder / 'finished').touch()
            clock.result(timeout=10)

        # Freeze an ordinary membership in this disposable database before
        # the next renewal. Restoring a term must never reverse a local pause.
        sql("""
            UPDATE public.organization_memberships m SET status='paused_by_manager'
            FROM lab_registration.manager_activation_receipts r
            WHERE m.organization_id=r.organization_id AND m.id<>r.membership_id AND m.status='active';
        """)
        # Real overlapping transactions. Either writer may win the compare-and-append.
        attempt = """
            BEGIN;
            SET LOCAL statement_timeout = '4s';
            SELECT lab_registration.renew_laboratory(u.id::text,u.security_version,s.epoch,
                r.application_id::text,2,'yearly',gen_random_uuid(),'01KD000000000000000000000X')
            FROM lab_registration.manager_activation_receipts r, public.users u,
                public.platform_role_assignments p, public.web_login_mode_state s
            WHERE p.user_id=u.id AND p.role_key='super_admin' AND p.revoked_at IS NULL AND s.id=1;
            SELECT pg_sleep(.25);
            COMMIT;
        """
        # Valid synthetic ULID audit references distinguish racing callers.
        racers = [workers.submit(sql, attempt.replace("X'", str(i) + "'"), True) for i in (7, 8)]
        if sorted(r.result().strip() for r in racers) != ['f', 't']:
            raise RuntimeError('Expected exactly one successful competing renewal.')

    sql("""
        DO $$
        DECLARE
            h lab_registration.laboratory_renewals%ROWTYPE;
            v bigint;
            e bigint;
        BEGIN
            SELECT * INTO STRICT h FROM lab_registration.laboratory_renewals WHERE revision=3;
            SELECT security_version INTO v FROM public.users WHERE id=h.reviewer_id;
            SELECT epoch INTO e FROM public.web_login_mode_state WHERE id=1;
            IF h.starts_at IS DISTINCT FROM (SELECT ends_at FROM lab_registration.laboratory_renewals WHERE revision=2)
            OR h.ends_at IS DISTINCT FROM lab_registration.term_end(h.starts_at,'yearly')
            OR NOT EXISTS (SELECT 1 FROM lab_registration.laboratory_renewals WHERE revision=2
                AND starts_at=recorded_at AND ends_at=lab_registration.term_end(starts_at,'monthly'))
            OR NOT lab_registration.renew_laboratory(h.reviewer_id::text,v,e,h.application_id::text,2,
                'yearly',h.request_id,'01KD0000000000000000000009')
            OR lab_registration.renew_laboratory(h.reviewer_id::text,v,e,h.application_id::text,2,
                'monthly',h.request_id,'01KD0000000000000000000009')
            OR (SELECT count(*) FROM public.organization_memberships WHERE status='paused_by_manager') <> 1
            OR (SELECT count(*) FROM lab_registration.laboratory_renewals) <> 2
            OR (SELECT count(*) FROM public.audit_events WHERE event='registration.subscription.renewed') <> 2
            THEN RAISE EXCEPTION 'Incorrect term, conflict, replay or audit count'; END IF;
            UPDATE public.organization_memberships m SET status='suspended'
            FROM lab_registration.manager_activation_receipts r WHERE r.membership_id=m.id;
            IF lab_registration.renew_laboratory(h.reviewer_id::text,v,e,h.application_id::text,3,
                'monthly',gen_random_uuid(),'01KD0000000000000000000009')
            THEN RAISE EXCEPTION 'Unexpected renewal for suspended manager'; END IF;
        END $$;
    """)
    print('PASS late monthly restart, early yearly carry, concurrent writers, replay, audit, preserved pause and suspended manager denial', flush=True)
