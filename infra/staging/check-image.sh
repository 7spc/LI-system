#!/usr/bin/env bash
# CI-only. Uses disposable credentials and loopback; no real database.
set -euo pipefail
image="${1:?pass local image name}"
key=$(openssl rand -base64 32)
password=$(openssl rand -hex 24)
hash=$(printf '%s' "$password" | docker run --rm -i --network none --entrypoint php "$image" \
  -r 'echo password_hash(stream_get_contents(STDIN), PASSWORD_BCRYPT, ["cost" => 10]);')
name="li-preview-gate-$(openssl rand -hex 8)"
trap 'docker rm -f "$name" >/dev/null 2>&1 || true' EXIT
export APP_KEY="base64:$key" STAGING_GATE_BCRYPT="$hash" STAGING_GATE_USER=synthetic-ci
config=(-e LI_SYNTHETIC_PREVIEW=true -e APP_ENV=local -e MAIL_MAILER=smtp
  -e APP_URL=https://preview.example.test -e FRONTEND_URL=https://preview.example.test
  -e APP_KEY -e STAGING_GATE_USER -e DB_HOST=127.0.0.1 -e DB_DATABASE=synthetic_test
  -e DB_USERNAME=unused_fixture -e DB_PASSWORD=unused_fixture)

if docker run --rm --network none "${config[@]}" "$image"; then
  printf '%s\n' 'Missing credential unexpectedly allowed startup.' >&2
  exit 1
fi
docker run -d --name "$name" -p 127.0.0.1::10000 "${config[@]}" -e STAGING_GATE_BCRYPT "$image" >/dev/null
address=$(docker port "$name" 10000/tcp)
base="http://$address"
get_status() { curl --silent --max-time 3 --output /dev/null --write-out '%{http_code}' "$@"; }
for i in {1..20}; do
  if [[ $(get_status "$base/" || true) == 401 ]]; then break; fi
  sleep 1
done
for route in / /up /identity /landing/styles.css; do
  [[ $(get_status "$base$route") == 401 ]]
done
[[ $(get_status --user 'synthetic-ci:wrong' "$base/identity") == 401 ]]
[[ $(get_status --user "synthetic-ci:$password" "$base/landing/styles.css") == 200 ]]
printf '%s\n' 'PASS: protected routes and assets reject anonymous/wrong credentials; authorized CSS succeeds.'
