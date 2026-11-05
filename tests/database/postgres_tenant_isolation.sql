-- PostgreSQL 16: RLS must deny cross-tenant access for a non-owner role.
CREATE ROLE li_app LOGIN PASSWORD 'synthetic_test_only';
CREATE TABLE tenants (id bigint PRIMARY KEY);
CREATE TABLE patients (
 id bigint NOT NULL, tenant_id bigint NOT NULL REFERENCES tenants(id),
 PRIMARY KEY (tenant_id,id)
);
CREATE TABLE orders (
 id bigint NOT NULL, tenant_id bigint NOT NULL, patient_id bigint NOT NULL,
 PRIMARY KEY (tenant_id,id),
 FOREIGN KEY (tenant_id,patient_id) REFERENCES patients(tenant_id,id)
);
INSERT INTO tenants VALUES (1),(2);
INSERT INTO patients VALUES (10,1),(20,2);
INSERT INTO orders VALUES (100,1,10);
ALTER TABLE patients ENABLE ROW LEVEL SECURITY;
ALTER TABLE patients FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_patients ON patients TO li_app
 USING (tenant_id = NULLIF(current_setting('li.tenant_id',true),'')::bigint)
 WITH CHECK (tenant_id = NULLIF(current_setting('li.tenant_id',true),'')::bigint);
GRANT SELECT,INSERT,UPDATE,DELETE ON patients TO li_app;
