-- Run on a disposable upgrade or restore. Assert effective runtime permissions.
BEGIN;
SET LOCAL ROLE li_app;
DO $$
DECLARE ref regclass;
BEGIN
    FOREACH ref IN ARRAY ARRAY['public.countries'::regclass, 'public.governorates'::regclass,
                                'public.districts'::regclass, 'public.subdistricts'::regclass] LOOP
        IF NOT has_table_privilege(current_user, ref, 'SELECT')
           OR has_any_column_privilege(current_user, ref, 'UPDATE,INSERT')
           OR has_table_privilege(current_user, ref, 'DELETE,TRUNCATE') THEN
            RAISE EXCEPTION 'Unexpected reference privileges on %', ref;
        END IF;
    END LOOP;
    IF (SELECT count(*) FROM governorates WHERE country_id='IQ') <> 19
       OR (SELECT count(*) FROM districts d JOIN governorates g ON g.id=d.governorate_id
           WHERE g.country_id='IQ') <> 20
       OR (SELECT count(*) FROM subdistricts s JOIN districts d ON d.id=s.district_id
           JOIN governorates g ON g.id=d.governorate_id WHERE g.country_id='IQ') <> 24
       OR NOT EXISTS (SELECT 1 FROM districts d JOIN governorates g ON g.id=d.governorate_id
           WHERE g.country_id='IQ' AND g.code='LI-IQ-HALABJA' AND d.code='LI-IQ-HALABJA-KHURMAL')
       OR EXISTS (SELECT 1 FROM subdistricts WHERE code='LI-IQ-HALABJA-KHURMAL')
    THEN RAISE EXCEPTION 'Incorrect partial reference hierarchy'; END IF;
END $$;
ROLLBACK;
