#!/usr/bin/env bash
# Disposable, loopback-only rehearsal. Never point this at external PostgreSQL.
set -Eeuo pipefail
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
if [[ "${LI_CODESPACE_CI:-}" == 1 && "${CI:-}" == true ]]; then
  origin=http://127.0.0.1:8080
  secure=false
else
  [[ "${CODESPACES:-}" == true ]] || { echo 'Refused: run inside the private GitHub Codespace.' >&2; exit 1; }
  [[ "${CODESPACE_NAME:-}" =~ ^[A-Za-z0-9-]+$ && "${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN:-}" == app.github.dev ]] \
    || { echo 'Refused: unrecognized Codespaces preview domain.' >&2; exit 1; }
  origin="https://$CODESPACE_NAME-8080.$GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN"
  secure=true
fi
[[ "${EUID}" == 0 ]] || { echo 'Refused: use the disposable preview container.' >&2; exit 1; }

# Bounded background helper; Azure/GitHub billing is stopped separately in GitHub.
if [[ "${1:-}" != --worker ]]; then
  nohup bash "$0" --worker </dev/null >/tmp/li-codespaces-preview.log 2>&1 &
  echo 'Preparing disposable LI-System preview. Open forwarded port 8080 only after it is shown as Private.'
  exit 0
fi
exec 9>/tmp/li-codespaces-preview.lock
flock -n 9 || exit 0
umask 077
dir=$(mktemp -d /tmp/li-codespaces.XXXXXX)
chmod 0711 "$dir"
pgdata="$dir/pg"
pwfile="$dir/init-password"
install -d -o postgres -g postgres -m 0700 "$pgdata"
install -m 0600 -o postgres -g postgres /dev/null "$pwfile"
owner_password=$(openssl rand -hex 24)
app_password=$(openssl rand -hex 24)
app_key=$(openssl rand -base64 32)
printf '%s\n' "$owner_password" >"$pwfile"
running=false
cleanup() {
  if [[ $running == true ]]; then runuser -u postgres -- pg_ctl -D "$pgdata" -m fast -w stop >/dev/null || true; fi
  rm -rf -- "$dir"
}
trap cleanup EXIT
runuser -u postgres -- initdb -U li_fixture_owner -D "$pgdata" --encoding=UTF8 --no-locale --auth=scram-sha-256 --pwfile="$pwfile" >/dev/null
rm -- "$pwfile"
runuser -u postgres -- pg_ctl -D "$pgdata" -l "$pgdata/postgres.log" -w -o \
  "-h 127.0.0.1 -p 55437 -k '' -c log_min_error_statement=panic" start >/dev/null
running=true

db=(env "PGPASSWORD=$owner_password" psql -X -h 127.0.0.1 -p 55437 -U li_fixture_owner -v ON_ERROR_STOP=1)
# Passwords are random hex, isolated to this loopback fixture, and never printed.
"${db[@]}" -d postgres >/dev/null <<SQL
CREATE DATABASE li_codespaces_fixture;
CREATE ROLE li_app LOGIN PASSWORD '$app_password' NOSUPERUSER NOBYPASSRLS NOCREATEDB NOCREATEROLE;
SQL
cd "$root/backend"
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --prefer-dist --no-progress
base=("PATH=$PATH" "HOME=$HOME" APP_ENV=testing APP_DEBUG=false "APP_KEY=base64:$app_key" "APP_URL=$origin"
  "FRONTEND_URL=$origin" DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=55437 DB_DATABASE=li_codespaces_fixture
  DB_SSLMODE=disable CACHE_STORE=database SESSION_DRIVER=database "SESSION_SECURE_COOKIE=$secure"
  MAIL_MAILER=array LOG_CHANNEL=stderr LI_WEB_REALM_SEPARATION_ENABLED=true
  LABORATORY_EMAIL_CONFIRMATION_ENABLED=false LABORATORY_REVIEW_QUEUE_ENABLED=false
  LABORATORY_APPROVAL_PILOT_ENABLED=false LABORATORY_EVIDENCE_PILOT_ENABLED=false
  LABORATORY_MANAGER_SETUP_PILOT_ENABLED=false LABORATORY_MANAGER_ACTIVATION_PILOT_ENABLED=false
  LABORATORY_EXISTING_MANAGER_ACTIVATION_PILOT_ENABLED=false)
env -i "${base[@]}" DB_USERNAME=li_fixture_owner "DB_PASSWORD=$owner_password" php artisan migrate --force --no-interaction
"${db[@]}" -d li_codespaces_fixture -f "$root/scripts/database/grant_runtime.sql" >/dev/null
# This file lives outside the checkout and web root, is mode 0600, and expires with the server.
env -i "${base[@]}" LI_CODESPACE_FIXTURE=1 DB_USERNAME=li_fixture_owner "DB_PASSWORD=$owner_password" \
  php "$root/.devcontainer/seed-preview-login.php" >"$dir/sign-in.json"
unset owner_password
echo 'LI-System preview is starting for a maximum of 30 minutes (synthetic only).'
env -i "${base[@]}" DB_USERNAME=li_app "DB_PASSWORD=$app_password" timeout 1800 php -S 127.0.0.1:8080 -t public tests/Support/router.php
