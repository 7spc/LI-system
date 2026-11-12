\set ON_ERROR_STOP on
-- Synthetic PostgreSQL RLS integration. Run as postgres in disposable CI database.
CREATE ROLE li_runtime NOLOGIN NOSUPERUSER NOBYPASSRLS;
CREATE SCHEMA li_test;
CREATE TABLE li_test.organizations(id uuid PRIMARY KEY);
CREATE TABLE li_test.patients (
 organization_id uuid NOT NULL REFERENCES li_test.organizations(id),
 id uuid NOT NULL,
 name text NOT NULL,
 PRIMARY KEY(organization_id,id)
);
CREATE TABLE li_test.orders (
 organization_id uuid NOT NULL,
 id uuid NOT NULL,
 patient_id uuid NOT NULL,
 PRIMARY KEY(organization_id,id),
 FOREIGN KEY (organization_id,patient_id) REFERENCES li_test.patients(organization_id,id)
);
INSERT INTO li_test.organizations VALUES ('00000000-0000-0000-0000-000000000001'),('00000000-0000-0000-0000-000000000002');
INSERT INTO li_test.patients VALUES
('00000000-0000-0000-0000-000000000001','10000000-0000-0000-0000-000000000001','synthetic A'),
('00000000-0000-0000-0000-000000000002','20000000-0000-0000-0000-000000000002','synthetic B');
ALTER TABLE li_test.patients ENABLE ROW LEVEL SECURITY;
ALTER TABLE li_test.patients FORCE ROW LEVEL SECURITY;
ALTER TABLE li_test.orders ENABLE ROW LEVEL SECURITY;
ALTER TABLE li_test.orders FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_patients ON li_test.patients TO li_runtime
 USING (organization_id = NULLIF(current_setting('li.organization_id',true),'')::uuid)
 WITH CHECK (organization_id = NULLIF(current_setting('li.organization_id',true),'')::uuid);
CREATE POLICY tenant_orders ON li_test.orders TO li_runtime
 USING (organization_id = NULLIF(current_setting('li.organization_id',true),'')::uuid)
 WITH CHECK (organization_id = NULLIF(current_setting('li.organization_id',true),'')::uuid);
GRANT USAGE ON SCHEMA li_test TO li_runtime;
GRANT SELECT,INSERT,UPDATE,DELETE ON li_test.patients,li_test.orders TO li_runtime;
-- SET ROLE models a non-owner app connection; owner must never be used for runtime.
SET ROLE li_runtime;
DO $$
BEGIN
 IF (SELECT count(*) FROM li_test.patients) <> 0 THEN RAISE EXCEPTION 'missing tenant context exposed rows'; END IF;
END $$;
BEGIN;
SET LOCAL li.organization_id = '00000000-0000-0000-0000-000000000001';
DO $$
BEGIN
 IF (SELECT count(*) FROM li_test.patients) <> 1 THEN RAISE EXCEPTION 'tenant A visibility incorrect'; END IF;
 IF EXISTS (SELECT 1 FROM li_test.patients WHERE name='synthetic B') THEN RAISE EXCEPTION 'cross-tenant read'; END IF;
END $$;
DO $$
BEGIN
 BEGIN
  INSERT INTO li_test.patients VALUES ('00000000-0000-0000-0000-000000000002','30000000-0000-0000-0000-000000000003','forbidden');
  RAISE EXCEPTION 'cross-tenant insert unexpectedly succeeded';
 EXCEPTION WHEN insufficient_privilege THEN NULL;
 END;
END $$;
INSERT INTO li_test.orders VALUES ('00000000-0000-0000-0000-000000000001','40000000-0000-0000-0000-000000000004','10000000-0000-0000-0000-000000000001');
DO $$
BEGIN
 BEGIN
  INSERT INTO li_test.orders VALUES ('00000000-0000-0000-0000-000000000001','50000000-0000-0000-0000-000000000005','20000000-0000-0000-0000-000000000002');
  RAISE EXCEPTION 'cross-tenant FK unexpectedly succeeded';
 EXCEPTION WHEN foreign_key_violation THEN NULL;
 END;
END $$;
COMMIT;
DO $$
BEGIN
 IF (SELECT count(*) FROM li_test.patients) <> 0 THEN RAISE EXCEPTION 'SET LOCAL context leaked outside transaction'; END IF;
END $$;
RESET ROLE;
DROP SCHEMA li_test CASCADE;
DROP ROLE li_runtime;
