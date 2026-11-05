-- MySQL 8.0: composite tenant FKs must reject cross-tenant references.
CREATE DATABASE IF NOT EXISTS li_tenant_test;
USE li_tenant_test;
CREATE TABLE tenants (id BIGINT PRIMARY KEY);
CREATE TABLE patients (
 id BIGINT NOT NULL, tenant_id BIGINT NOT NULL,
 PRIMARY KEY (tenant_id,id),
 FOREIGN KEY (tenant_id) REFERENCES tenants(id)
);
CREATE TABLE orders (
 id BIGINT NOT NULL, tenant_id BIGINT NOT NULL, patient_id BIGINT NOT NULL,
 PRIMARY KEY (tenant_id,id),
 FOREIGN KEY (tenant_id,patient_id) REFERENCES patients(tenant_id,id)
);
INSERT INTO tenants VALUES (1),(2);
INSERT INTO patients VALUES (10,1),(10,2),(20,2);
INSERT INTO orders VALUES (100,1,10);
-- MySQL will reject an order in tenant 1 pointing to patient 20 in tenant 2.
-- The test runner must assert that this INSERT fails with an FK error.
