#!/usr/bin/env bash
set -euo pipefail
umask 077
repo=$PWD
sha=21d155ebdce375e3aaf922af4d714503adb0e7a1
[[ $(git rev-parse HEAD) == "$sha" ]]
cmp Dockerfile infra/staging/Dockerfile
d=$(mktemp -d)
net=li-preflight-net
cleanup() {
  docker rm -f li-preflight-gateway li-preflight-web li-preflight-pg >/dev/null 2>&1 || true
  docker network rm "$net" >/dev/null 2>&1 || true
}
trap cleanup EXIT
mkdir "$d/context" "$d/certs"
git archive HEAD Dockerfile backend/composer.json backend/composer.lock backend/artisan \
  backend/app backend/bootstrap backend/config backend/database backend/public backend/resources \
  backend/routes infra/staging/apache.conf infra/staging/entrypoint.sh | tar --same-permissions -xf - -C "$d/context"
# Only tracked deployment source keeps archive permissions; private runner secrets stay 0600.
docker build --tag li-preflight:21d155e "$d/context"
openssl req -new -x509 -newkey rsa:2048 -nodes -days 1 -subj /CN=LI-ephemeral-CI-CA \
  -keyout "$d/ca.key" -out "$d/certs/ca.pem" >/dev/null 2>&1
for host in pg.test li-preview.test; do
  openssl req -new -newkey rsa:2048 -nodes -subj "/CN=$host" \
    -keyout "$d/certs/$host.key" -out "$d/$host.csr" >/dev/null 2>&1
  printf 'subjectAltName=DNS:%s\nextendedKeyUsage=serverAuth\n' "$host" > "$d/ext"
  openssl x509 -req -in "$d/$host.csr" -CA "$d/certs/ca.pem" -CAkey "$d/ca.key" -CAcreateserial \
    -days 1 -extfile "$d/ext" -out "$d/certs/$host.crt" >/dev/null 2>&1
done
chmod 755 "$d/certs"; chmod 644 "$d/certs/"*.crt "$d/certs/ca.pem"
sudo chown 999:999 "$d/certs/pg.test.key"; sudo chmod 600 "$d/certs/pg.test.key"
docker network create "$net" >/dev/null
docker run --detach --name li-preflight-pg --network "$net" --network-alias pg.test \
  -e POSTGRES_DB=li_test -e POSTGRES_PASSWORD=synthetic-pg-owner-ci-only \
  -v "$d/certs:/certs:ro" postgres:16 \
  -c ssl=on -c ssl_cert_file=/certs/pg.test.crt -c ssl_key_file=/certs/pg.test.key >/dev/null
for i in {1..25}; do docker exec li-preflight-pg pg_isready -h 127.0.0.1 -U postgres -d li_test >/dev/null 2>&1 && break; sleep 1; done
docker exec li-preflight-pg pg_isready -h 127.0.0.1 -U postgres -d li_test >/dev/null
export APP_KEY="base64:$(openssl rand -base64 32)"
base=(--rm --network "$net" --entrypoint php -v "$d/certs/ca.pem:/etc/ssl/certs/ca-certificates.crt:ro"
  -e APP_ENV=testing -e APP_KEY -e PGSSLROOTCERT=/etc/ssl/certs/ca-certificates.crt
  -e DB_HOST=pg.test -e DB_DATABASE=li_test -e DB_USERNAME=postgres -e DB_PASSWORD=synthetic-pg-owner-ci-only)
docker run "${base[@]}" li-preflight:21d155e artisan migrate --force
docker exec -i li-preflight-pg psql -X -v ON_ERROR_STOP=1 -U postgres -d li_test \
  -c "CREATE ROLE li_app LOGIN NOSUPERUSER NOBYPASSRLS PASSWORD 'synthetic-pg-runtime-ci-only';" >/dev/null
docker exec -i li-preflight-pg psql -X -v ON_ERROR_STOP=1 -U postgres -d li_test < scripts/database/grant_runtime.sql >/dev/null
docker run "${base[@]}" -v "$repo/backend/tests/Support/browser_realm_seed.php:/var/www/html/tests/Support/browser_realm_seed.php:ro" \
  li-preflight:21d155e tests/Support/browser_realm_seed.php > "$d/fixture.json"
# Use a separate CI-only gateway secret; it is never reused outside the runner.
export gate="$(openssl rand -hex 24)"
export STAGING_GATE_BCRYPT="$(printf '%s' "$gate" | docker run --rm -i --network none --entrypoint php li-preflight:21d155e -r 'echo password_hash(stream_get_contents(STDIN), PASSWORD_BCRYPT, ["cost"=>10]);')"
docker run -d --name li-preflight-web --network "$net" -p 127.0.0.1:18080:10000 -v "$d/certs/ca.pem:/etc/ssl/certs/ca-certificates.crt:ro" \
  -e LI_SYNTHETIC_PREVIEW=true -e STAGING_GATE_USER=synthetic-ci -e STAGING_GATE_BCRYPT \
  -e APP_URL=https://li-preview.test -e FRONTEND_URL=https://li-preview.test -e APP_KEY \
  -e LI_WEB_REALM_SEPARATION_ENABLED=true -e DB_HOST=pg.test -e DB_DATABASE=li_test \
  -e DB_USERNAME=li_app -e DB_PASSWORD=synthetic-pg-runtime-ci-only li-preflight:21d155e >/dev/null
diagnostic="$(dirname "${BASH_SOURCE[0]}")/check-preview-rate-counter.php"
docker cp "$diagnostic" li-preflight-web:/tmp/check-preview-rate-counter.php
diagnostic_rc=0
docker exec -w /var/www/html -e LI_SYNTHETIC_PREVIEW=false li-preflight-web \
  php /tmp/check-preview-rate-counter.php || diagnostic_rc=$?
[[ "$diagnostic_rc" == 2 ]]
docker exec -w /var/www/html -e APP_ENV=production -e DB_SSLMODE=verify-full \
  -e PGSSLROOTCERT=/etc/ssl/certs/ca-certificates.crt -e CACHE_STORE=database \
  li-preflight-web php /tmp/check-preview-rate-counter.php
cat > "$d/gateway.conf" <<'NGINX'
server {
  listen 443 ssl;
  ssl_certificate /certs/li-preview.test.crt;
  ssl_certificate_key /certs/li-preview.test.key;
  location / {
    proxy_pass http://li-preflight-web:10000;
    proxy_set_header Host $http_host;
    proxy_set_header X-Forwarded-Proto https;
  }
}
NGINX
chmod 644 "$d/gateway.conf"
docker run -d --name li-preflight-gateway --network "$net" -p 127.0.0.1:18443:443 \
  -v "$d/certs:/certs:ro" -v "$d/gateway.conf:/etc/nginx/conf.d/default.conf:ro" nginx:stable-alpine >/dev/null
origin=https://li-preview.test
jar="$d/session"
touch "$jar"
hc=(curl --silent --show-error --max-time 6 --noproxy '*' --cacert "$d/certs/ca.pem" --connect-to li-preview.test:443:127.0.0.1:18443)
auth=(--user "synthetic-ci:$gate" -b "$jar" -c "$jar")
request() { "${hc[@]}" --output "$d/body" --write-out '%{http_code}' "$@"; }
for i in {1..20}; do [[ "$(request "$origin/" 2>/dev/null || true)" == 401 ]] && break; sleep 1; done
failed=0
for path in / /up /platform/sign-in /platform/dashboard /landing/styles.css; do
  edge_status=$(request "$origin$path" || true)
  web_status=$(curl -sS --max-time 6 --noproxy '*' --output /dev/null --write-out '%{http_code}' "http://127.0.0.1:18080$path" || true)
  printf 'Anonymous %s edge=%s origin=%s\n' "$path" "$edge_status" "$web_status"
  if [[ "$edge_status" != 401 || "$web_status" != 401 ]]; then failed=1; fi
done
(( failed == 0 )) || { echo "Anonymous denial did not match the policy"; exit 1; }
[[ $(request "${auth[@]}" "$origin/platform/sign-in") == 200 ]] || { echo 'Protected sign-in failed'; exit 1; }
[[ $(request "${auth[@]}" "$origin/platform/dashboard") == 401 ]] || { echo 'Login gate failed'; exit 1; }
csrf() {
  [[ $(request "${auth[@]}" "$origin/api/v1/auth/csrf") == 200 ]]
  jq -er .csrf_token "$d/body"
}
token=$(csrf)
jq -c '{email:.platform_totp.email,password:"Synthetic!Password123"}' "$d/fixture.json" > "$d/login.json"
api=(--header 'Accept: application/json' --header 'Content-Type: application/json')
[[ $(request "${auth[@]}" "${api[@]}" -H "X-CSRF-TOKEN: $token" --data-binary @"$d/login.json" "$origin/api/v1/platform/auth/login") == 200 ]] || { echo 'Synthetic password login failed'; exit 1; }
[[ $(request "${auth[@]}" "$origin/platform/dashboard") == 403 ]] || { echo 'MFA gate failed'; exit 1; }
awk -F '\t' '$6 == "li_session" && $4 == "TRUE" { good=1 } END {exit !good}' "$jar"
token=$(csrf)
python3 - "$d/fixture.json" > "$d/mfa.json" <<'PY'
import base64, hashlib, hmac, json, struct, sys, time
with open(sys.argv[1]) as f:
    seed = json.load(f)["platform_totp"]["authenticator_seed"]
key = base64.b32decode(seed)
wait = 30 - (time.time() % 30)
if wait < 4:
    time.sleep(wait + 0.2)
digest = hmac.new(key, struct.pack(">Q", int(time.time()) // 30), hashlib.sha1).digest()
offset = digest[-1] & 15
number = (int.from_bytes(digest[offset:offset + 4], "big") & 0x7fffffff) % 1000000
print(json.dumps({"code": f"{number:06d}"}))
PY
[[ $(request "${auth[@]}" "${api[@]}" -H "X-CSRF-TOKEN: $token" --data-binary @"$d/mfa.json" "$origin/api/v1/auth/mfa/challenge") == 204 ]] || { echo 'Synthetic authenticator check failed'; exit 1; }
[[ $(request "${auth[@]}" "$origin/platform/dashboard") == 200 ]] || { echo 'Authenticated dashboard failed'; exit 1; }
echo 'PASS: HTTPS edge, verify-full PostgreSQL, restricted runtime, anonymous denial, secure session, synthetic MFA, real dashboard.'
