#!/usr/bin/env bash
# Requires PostgreSQL binaries in PATH; starts a new disposable loopback cluster.
set -euo pipefail
umask 077
mode=${1:-}
if [[ $# -gt 1 || ( -n $mode && $mode != --dashboard ) ]]; then
    echo 'Usage: rehearse.sh [--dashboard]' >&2
    exit 2
fi
export LC_ALL=C TZ=UTC
unset PGHOST PGHOSTADDR PGPORT PGDATABASE PGUSER PGPASSWORD PGPASSFILE PGSERVICE PGSERVICEFILE PGOPTIONS PGSSLMODE
export PGAPPNAME=li-stage4-synthetic PGCONNECT_TIMEOUT=5 PGSSLMODE=disable
dir=$(mktemp -d)
port=${STAGE4_FIXTURE_PORT:-54829}
[[ $port =~ ^[0-9]{5}$ ]] && (( 10#$port >= 49152 && 10#$port <= 65535 ))
here=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
cleanup() { pg_ctl -D "$dir/data" -m fast -w stop >/dev/null 2>&1 || true; }
trap cleanup EXIT
printf 'Synthetic snapshot: %s\n' "$dir"
password() { od -An -N24 -tx1 /dev/urandom | tr -d ' \n'; }
bootstrap_pw=$(password)
owner_pw=$(password)
intake_pw=$(password)
reader_pw=$(password)
decider_pw=$(password)
printf '%s\n' "$bootstrap_pw" > "$dir/bootstrap-password"
export PGPASSFILE="$dir/pgpass"
printf '127.0.0.1:%s:*:%s:%s\n' \
    "$port" stage4_fixture_bootstrap "$bootstrap_pw" \
    "$port" stage4_fixture_owner "$owner_pw" \
    "$port" stage4_fixture_intake "$intake_pw" \
    "$port" stage4_fixture_reader "$reader_pw" \
    "$port" stage5_fixture_decider "$decider_pw" > "$PGPASSFILE"
initdb -D "$dir/data" -U stage4_fixture_bootstrap --auth=scram-sha-256 \
    --pwfile="$dir/bootstrap-password" --no-locale >/dev/null
# Discard the extra password copy; pgpass stays private in the snapshot directory.
: > "$dir/bootstrap-password"
start() {
    pg_ctl -D "$dir/data" -l "$dir/server.log" -w start \
        -o "-h 127.0.0.1 -p $port -c unix_socket_directories='' -c timezone=UTC -c statement_timeout=5000 -c lock_timeout=2000" >/dev/null
}
sql() { psql -XqAt -v ON_ERROR_STOP=1 -h 127.0.0.1 -p "$port" -U "$1" -d "$2" "${@:3}"; }
owner=stage4_fixture_owner
intake=stage4_fixture_intake
reader=stage4_fixture_reader
db=li_stage4_persistence_test
start
# Pipe generated credentials over stdin; never put them in process arguments.
{
    printf '\\set owner_pw %s\n\\set intake_pw %s\n\\set reader_pw %s\n\\set decider_pw %s\n' "$owner_pw" "$intake_pw" "$reader_pw" "$decider_pw"
    cat <<'SQL'
CREATE ROLE stage4_fixture_owner LOGIN NOSUPERUSER NOBYPASSRLS PASSWORD :'owner_pw';
CREATE ROLE stage4_fixture_intake LOGIN NOSUPERUSER NOBYPASSRLS PASSWORD :'intake_pw';
CREATE ROLE stage4_fixture_reader LOGIN NOSUPERUSER NOBYPASSRLS PASSWORD :'reader_pw';
CREATE ROLE stage5_fixture_decider LOGIN NOSUPERUSER NOBYPASSRLS PASSWORD :'decider_pw';
CREATE DATABASE li_stage4_persistence_test OWNER stage4_fixture_owner;
REVOKE CONNECT ON DATABASE li_stage4_persistence_test FROM PUBLIC;
GRANT CONNECT ON DATABASE li_stage4_persistence_test TO stage4_fixture_intake, stage4_fixture_reader, stage5_fixture_decider;
SQL
} | sql stage4_fixture_bootstrap postgres
sql "$owner" "$db" -f "$here/001-applications.sql"
id=01KB0000000000000000000A01
digest=$(printf 'stage4-rehearsal-proof-fixture' | sha256sum | cut -d ' ' -f 1)
apply() {
    sql "$intake" "$db" -v id="$id" -v digest="$digest" -v email="$1" -v district="$2" <<'SQL'
INSERT INTO stage4_fixture.applications
    (id, lab_name, contact_name, contact_email, governorate_id, district_id,
     subdistrict_id, proof_digest, proof_expires_at)
VALUES (:'id', 'Synthetic Diyala lab', 'Synthetic contact', :'email',
        '01KB0000000000000000000006', :'district', '01KB0000000000000000000202',
        :'digest', clock_timestamp() + interval '30 minutes');
SQL
}
scalar() { sql "$1" "$db" -c "$2"; }
expect_fail() {
    local pattern=$1
    shift
    if "$@" >"$dir/denial.log" 2>&1 || ! grep -Fq "$pattern" "$dir/denial.log"; then
        cat "$dir/denial.log" >&2
        exit 1
    fi
}
district=01KB0000000000000000000201
expect_fail check\ constraint apply not-synthetic@invalid.test "$district"
expect_fail check\ constraint apply lab@example.test 01KB0000000000000000000999
apply lab@example.test "$district"
[[ $(scalar "$reader" 'SELECT count(*) FROM stage4_fixture.review_queue') == 0 ]]
echo 'PASS: pending is invisible; other domains and unmapped districts are denied'
expect_fail 'permission denied' scalar "$reader" 'SELECT contact_email FROM stage4_fixture.applications'
expect_fail 'permission denied' scalar "$reader" 'DELETE FROM stage4_fixture.review_queue'
expect_fail 'permission denied' scalar "$intake" 'SELECT * FROM stage4_fixture.review_queue'
expect_fail 'permission denied' scalar "$intake" 'SELECT contact_email FROM stage4_fixture.applications'
echo 'PASS: intake and review permissions are separated; contact cannot be read by either'
restart() {
    pg_ctl -D "$dir/data" -m fast -w stop >/dev/null
    start
}
restart
[[ $(scalar "$reader" 'SELECT count(*) FROM stage4_fixture.review_queue') == 0 ]]
redeem() {
    sql "$intake" "$db" -v id="$id" -v digest="$1" <<'SQL'
WITH moment AS (SELECT clock_timestamp() AS checked_at), consumed AS (
    UPDATE stage4_fixture.applications a
    SET verified_at = moment.checked_at, proof_digest = NULL
    FROM moment
    WHERE a.id = :'id' AND a.proof_digest = :'digest' AND a.verified_at IS NULL
      AND a.proof_expires_at > moment.checked_at
    RETURNING a.id
)
SELECT count(*) FROM consumed;
SQL
}
[[ $(redeem "$(printf 'wrong synthetic fixture' | sha256sum | cut -d ' ' -f 1)") == 0 ]]
if [[ $mode == --dashboard ]]; then
    sql "$owner" "$db" -f "$here/002-plan-decisions.sql"
    expect_fail 'permission denied' scalar stage5_fixture_decider 'SELECT * FROM stage4_fixture.applications'
    expect_fail 'permission denied' scalar stage5_fixture_decider "UPDATE stage4_fixture.plan_decisions SET term = 'monthly'"
    root=$(cd -- "$here/../../.." && pwd)
    app_pw=$(password)
    printf '127.0.0.1:%s:*:li_app:%s\n' "$port" "$app_pw" >> "$PGPASSFILE"
    {
        printf '\\set app_pw %s\n' "$app_pw"
        cat <<'SQL'
CREATE ROLE li_app LOGIN NOSUPERUSER NOBYPASSRLS PASSWORD :'app_pw';
CREATE DATABASE li_stage4_local_iam OWNER stage4_fixture_bootstrap;
REVOKE CONNECT ON DATABASE li_stage4_local_iam FROM PUBLIC;
GRANT CONNECT ON DATABASE li_stage4_local_iam TO li_app;
SQL
    } | sql stage4_fixture_bootstrap postgres
    (
        cd -- "$root/backend"
        export APP_CONFIG_CACHE="$dir/unused-config-cache.php"
        export APP_ENV=testing APP_URL=http://127.0.0.1 APP_DEBUG=false APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=
        export DB_HOST=127.0.0.1 DB_PORT="$port" DB_DATABASE=li_stage4_local_iam DB_SSLMODE=disable MAIL_MAILER=array
        export SESSION_SECURE_COOKIE=false
        DB_USERNAME=stage4_fixture_bootstrap DB_PASSWORD="$bootstrap_pw" php artisan migrate --force --no-interaction
    )
    sql stage4_fixture_bootstrap li_stage4_local_iam -f "$root/scripts/database/grant_runtime.sql"
    (
        cd -- "$root/backend"
        export APP_CONFIG_CACHE="$dir/unused-config-cache.php"
        export APP_ENV=testing APP_URL=http://127.0.0.1 APP_DEBUG=false APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=
        export DB_HOST=127.0.0.1 DB_PORT="$port" DB_DATABASE=li_stage4_local_iam DB_SSLMODE=disable MAIL_MAILER=array
        export SESSION_SECURE_COOKIE=false DB_USERNAME=li_app DB_PASSWORD="$app_pw"
        export STAGE4_DISPOSABLE_DASHBOARD=1 STAGE4_DASHBOARD_OWNER="$bootstrap_pw"
        export STAGE4_DASHBOARD_READER="$reader_pw" STAGE4_DASHBOARD_INTAKE="$intake_pw"
        export STAGE5_DECIDER_PASSWORD="$decider_pw" STAGE5_FIXTURE_OWNER_PASSWORD="$owner_pw"
        php vendor/bin/phpunit tests/Verification/Stage4DurableDashboardTest.php
    )
else
    [[ $(redeem "$digest") == 1 ]]
fi
unset bootstrap_pw owner_pw intake_pw reader_pw decider_pw
[[ $(redeem "$digest") == 0 ]]
echo 'PASS: pending data survives PostgreSQL restart and confirmation is one-use'
restart
[[ $(scalar "$reader" "SELECT id || ':' || state FROM stage4_fixture.review_queue WHERE id = '$id'") == "$id:pending_review" ]]
[[ $(scalar "$intake" 'SELECT count(*) FROM stage4_fixture.applications WHERE proof_digest IS NOT NULL') == 0 ]]
expected=1
if [[ $mode == --dashboard ]]; then expected=51; fi
[[ $(scalar "$reader" 'SELECT count(*) FROM stage4_fixture.review_queue') == "$expected" ]]
echo 'PASS: expected verified rows persist after a second restart; proof cleared'

if [[ $mode == --dashboard ]]; then
    [[ $(scalar "$reader" "SELECT tier || ':' || term || ':' || state FROM stage4_fixture.plan_choice WHERE application_id = '$id'") == gold:yearly:approved_pending_setup ]]
    [[ $(scalar "$owner" 'SELECT COUNT(*) FROM stage4_fixture.plan_decision_audit') == 1 ]]
    echo 'PASS: one approved pending decision and audit survive PostgreSQL restart'
fi
