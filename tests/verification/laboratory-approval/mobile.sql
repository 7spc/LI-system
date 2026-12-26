-- V28 uses backend/database/lis/migrations/2026_12_26_000003_adopt_lis_mobile.php after phase-one.sql. Never replay the legacy bootstrap.
DO $$ BEGIN RAISE EXCEPTION 'Use V28 Laravel LIS migrations via local-dev/run.py'; END $$;
