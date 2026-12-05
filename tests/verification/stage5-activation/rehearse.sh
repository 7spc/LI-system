#!/usr/bin/env bash
set -euo pipefail
umask 077
export LC_ALL=C TZ=UTC
unset PGHOST PGHOSTADDR PGPORT PGDATABASE PGUSER PGPASSWORD PGPASSFILE PGSERVICE PGSERVICEFILE PGOPTIONS PGSSLMODE
export PGAPPNAME=li-stage5-synthetic PGCONNECT_TIMEOUT=5 PGSSLMODE=disable
port=${STAGE5_TEST_PORT:-54837}
[[ $port =~ ^[0-9]{5}$ ]] && (( 10#$port >= 49152 && 10#$port <= 65535 ))
here=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
dir=$(mktemp -d)
trap 'pg_ctl -D "$dir/data" -m fast -w stop >/dev/null 2>&1 || true' EXIT
bootstrap=stage5_fixture_bootstrap
owner=stage5_fixture_owner
runner=stage5_fixture_runner
db=li_stage5_activation_test
password() { od -An -N24 -tx1 /dev/urandom | tr -d ' \n'; }
boot_pw=$(password); owner_pw=$(password); runner_pw=$(password)
printf '%s\n' "$boot_pw" > "$dir/boot"
export PGPASSFILE="$dir/pgpass"
printf '127.0.0.1:%s:*:%s:%s\n' "$port" "$bootstrap" "$boot_pw" "$port" "$owner" "$owner_pw" "$port" "$runner" "$runner_pw" > "$PGPASSFILE"
initdb -D "$dir/data" -U "$bootstrap" --auth=scram-sha-256 --pwfile="$dir/boot" --no-locale > "$dir/init.log"
: > "$dir/boot"
start() { pg_ctl -D "$dir/data" -l "$dir/server.log" -w start -o "-h 127.0.0.1 -p $port -c unix_socket_directories='' -c timezone=UTC -c statement_timeout=12000" >/dev/null; }
sql() { psql -XqAt -v ON_ERROR_STOP=1 -h 127.0.0.1 -p "$port" -U "$1" -d "$2" "${@:3}"; }
value() { sql "$runner" "$db" -c "$1"; }
start
{
    printf '\\set owner_pw %s\n\\set runner_pw %s\n' "$owner_pw" "$runner_pw"
    cat <<'SQL'
CREATE ROLE stage5_fixture_owner LOGIN NOSUPERUSER NOBYPASSRLS PASSWORD :'owner_pw';
CREATE ROLE stage5_fixture_runner LOGIN NOSUPERUSER NOBYPASSRLS PASSWORD :'runner_pw';
CREATE DATABASE li_stage5_activation_test OWNER stage5_fixture_owner;
REVOKE CONNECT ON DATABASE li_stage5_activation_test FROM PUBLIC;
GRANT CONNECT ON DATABASE li_stage5_activation_test TO stage5_fixture_runner;
SQL
} | sql "$bootstrap" postgres
unset boot_pw owner_pw runner_pw
sql "$owner" "$db" -f "$here/contract.sql"
[[ $(value "SELECT COUNT(*) FROM stage5_fixture.terms") == 0 ]]
[[ -z $(value "SELECT stage5_fixture.activate('case-noauth')") ]]
[[ -z $(value "SELECT stage5_fixture.activate('case-unknown')") ]]
[[ $(value "SELECT COUNT(*) FROM stage5_fixture.audit") == 0 ]]
echo 'PASS: approval and incomplete setup leave the term and audit unset'
sql "$runner" "$db" >"$dir/rollback.out" <<'SQL'
BEGIN;
SELECT stage5_fixture.activate('case-rollback');
ROLLBACK;
SQL
[[ -s "$dir/rollback.out" ]]
[[ $(value "SELECT (SELECT COUNT(*) FROM stage5_fixture.terms) + (SELECT COUNT(*) FROM stage5_fixture.audit)") == 0 ]]
echo 'PASS: rollback leaves neither a term nor its activation audit'
sql "$owner" "$db" -c "ALTER TABLE stage5_fixture.audit ADD CHECK (approval_id <> 'case-audit')"
if sql "$runner" "$db" -v VERBOSITY=verbose -c "SELECT stage5_fixture.activate('case-audit')" >"$dir/audit-failure.out" 2>&1; then
    echo 'Expected the synthetic audit failure' >&2
    exit 1
fi
grep -q '23514' "$dir/audit-failure.out"
[[ $(value "SELECT (SELECT COUNT(*) FROM stage5_fixture.terms) + (SELECT COUNT(*) FROM stage5_fixture.audit)") == 0 ]]
echo 'PASS: failed audit write rolls back the term'

PGAPPNAME=stage5-first sql "$runner" "$db" >"$dir/first.out" <<'SQL' &
BEGIN;
SELECT stage5_fixture.activate('case-race');
-- Keep this transaction open until the other client is demonstrably waiting.
SELECT pg_sleep(3);
COMMIT;
SQL
first=$!
synchronized=false
for ((i=0;i<40;i++)); do
    if [[ $(value "SELECT COUNT(*) FROM pg_stat_activity WHERE application_name='stage5-first' AND wait_event='PgSleep'") == 1 ]]; then synchronized=true; break; fi
    sleep .05
done
[[ $synchronized == true ]]
PGAPPNAME=stage5-second sql "$runner" "$db" -c "SELECT stage5_fixture.activate('case-race')" >"$dir/second.out" &
second=$!
overlap=false
for ((i=0;i<40;i++)); do
    if [[ $(value "SELECT COUNT(*) FROM pg_stat_activity b JOIN pg_stat_activity a ON a.pid = ANY(pg_blocking_pids(b.pid)) WHERE b.application_name='stage5-second' AND a.application_name='stage5-first'") == 1 ]]; then overlap=true; break; fi
    sleep .05
done
wait "$first"
wait "$second"
[[ $overlap == true ]]
first_result=$(sed -n '1p' "$dir/first.out")
[[ -n $first_result && $first_result == "$(cat "$dir/second.out")" ]]
[[ $(value "SELECT COUNT(*) FROM stage5_fixture.terms") == 1 ]]
[[ $(value "SELECT COUNT(*) FROM stage5_fixture.audit WHERE approval_id = 'case-race'") == 1 ]]
[[ $(value "SELECT a.tier || ':' || a.revision || ':' || a.term FROM stage5_fixture.terms t JOIN stage5_fixture.approvals a ON a.id = t.approval_id WHERE a.id = 'case-race'") == gold:1:yearly ]]
echo 'PASS: overlapping activations share one timestamp, one term, one audit and the approved plan revision'

pg_ctl -D "$dir/data" -m fast -w stop >/dev/null
start
[[ $(value "SELECT stage5_fixture.activate('case-race')") == "$first_result" ]]
[[ $(value "SELECT COUNT(*) FROM stage5_fixture.audit a JOIN stage5_fixture.terms t ON a.approval_id = t.approval_id AND a.occurred_at = t.effective_at") == 1 ]]
echo 'PASS: restart and retry preserve the original start and audit'
