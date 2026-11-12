\set ON_ERROR_STOP on
-- Disposable CI database only. Never run against a production database.
CREATE ROLE li_ci_runtime LOGIN PASSWORD 'synthetic_ci_only' NOSUPERUSER NOBYPASSRLS NOCREATEDB NOCREATEROLE;
CREATE SCHEMA li_ci;
CREATE TABLE li_ci.organizations (id char(26) PRIMARY KEY);
CREATE TABLE li_ci.patients (
  organization_id char(26) NOT NULL REFERENCES li_ci.organizations(id),
  id char(26) NOT NULL,
  name text NOT NULL,
  PRIMARY KEY (organization_id, id)
);
CREATE TABLE li_ci.orders (
  organization_id char(26) NOT NULL,
  id char(26) NOT NULL,
  patient_id char(26) NOT NULL,
  PRIMARY KEY (organization_id, id),
  FOREIGN KEY (organization_id, patient_id)
    REFERENCES li_ci.patients (organization_id, id)
);
INSERT INTO li_ci.organizations VALUES
('01ARZ3NDEKTSV4RRFFQ69G5FAV'),
('01ARZ3NDEKTSV4RRFFQ69G5FAW');
INSERT INTO li_ci.patients VALUES
('01ARZ3NDEKTSV4RRFFQ69G5FAV', '01ARZ3NDEKTSV4RRFFQ69G5FAX', 'synthetic A'),
('01ARZ3NDEKTSV4RRFFQ69G5FAW', '01ARZ3NDEKTSV4RRFFQ69G5FAY', 'synthetic B');
ALTER TABLE li_ci.patients ENABLE ROW LEVEL SECURITY;
ALTER TABLE li_ci.patients FORCE ROW LEVEL SECURITY;
ALTER TABLE li_ci.orders ENABLE ROW LEVEL SECURITY;
ALTER TABLE li_ci.orders FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_patients ON li_ci.patients TO li_ci_runtime
  USING (organization_id = NULLIF(current_setting('li.organization_id', true), '')::char(26))
  WITH CHECK (organization_id = NULLIF(current_setting('li.organization_id', true), '')::char(26));
CREATE POLICY tenant_orders ON li_ci.orders TO li_ci_runtime
  USING (organization_id = NULLIF(current_setting('li.organization_id', true), '')::char(26))
  WITH CHECK (organization_id = NULLIF(current_setting('li.organization_id', true), '')::char(26));
GRANT USAGE ON SCHEMA li_ci TO li_ci_runtime;
GRANT SELECT, INSERT, UPDATE, DELETE ON li_ci.patients, li_ci.orders TO li_ci_runtime;
