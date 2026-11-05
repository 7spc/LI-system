#!/usr/bin/env bash
set -euo pipefail
# Requires MYSQL_HOST, MYSQL_PWD, PGHOST, PGPASSWORD in isolated CI only.
: "${MYSQL_HOST:?missing MYSQL_HOST}"
: "${MYSQL_PWD:?missing MYSQL_PWD}"
: "${PGHOST:?missing PGHOST}"
: "${PGPASSWORD:?missing PGPASSWORD}"
MYSQL=(mysql --protocol=tcp -h "$MYSQL_HOST" -u root --batch --skip-column-names)
PSQL=(psql -v ON_ERROR_STOP=1 -U postgres -d postgres -X -qAt)
echo "Testing MySQL tenant-aware foreign keys"
"${MYSQL[@]}" < tests/database/mysql_tenant_isolation.sql
if "${MYSQL[@]}" li_tenant_test -e 'INSERT INTO orders VALUES (101,1,20);' >/tmp/li-mysql-negative.out 2>&1; then
  echo "FAIL: MySQL accepted cross-tenant patient FK"; exit 1
fi
if ! grep -Eq 'foreign key constraint fails|Cannot add or update a child row' /tmp/li-mysql-negative.out; then
  echo "FAIL: MySQL rejected for unexpected reason"; cat /tmp/li-mysql-negative.out; exit 1
fi
echo "PASS: MySQL rejected cross-tenant FK"
echo "Testing PostgreSQL tenant RLS"
"${PSQL[@]}" -f tests/database/postgres_tenant_isolation.sql
visible=$("${PSQL[@]}" -c "BEGIN; SET LOCAL ROLE li_app; SET LOCAL li.tenant_id='1'; SELECT count(*) FROM patients; COMMIT;" | grep -E '^[0-9]+$' | tail -1)
test "$visible" = 1 || { echo "FAIL: expected one tenant-1 patient, got $visible"; exit 1; }
echo "PASS: PostgreSQL tenant-1 reads only own patient"
if "${PSQL[@]}" -c "BEGIN; SET LOCAL ROLE li_app; SET LOCAL li.tenant_id='1'; INSERT INTO patients(id,tenant_id) VALUES (30,2); COMMIT;" >/tmp/li-pg-negative.out 2>&1; then
  echo "FAIL: PostgreSQL accepted cross-tenant insert"; exit 1
fi
grep -q 'row-level security policy' /tmp/li-pg-negative.out || { echo "FAIL: unexpected PG error"; cat /tmp/li-pg-negative.out; exit 1; }
echo "PASS: PostgreSQL RLS rejected cross-tenant write"
echo "NOTE: database constraints and RLS only; no API, session or clinical tests."
