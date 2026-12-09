#!/usr/bin/env bash
# Container-only CI check. Never print the fixture, cookies, or response bodies.
set -Eeuo pipefail
[[ ${CI:-} == true && ${LI_CODESPACE_CI:-} == 1 ]] || exit 1
umask 077
origin=http://127.0.0.1:8080
fixtures=(/tmp/li-codespaces.*/sign-in.json)
[[ ${#fixtures[@]} == 1 && -f "${fixtures[0]}" && $(stat -c '%a' "${fixtures[0]}") == 600 ]]
work=$(mktemp -d)
trap 'rm -f -- "$work"/{body,cookies,login,factor}; rmdir -- "$work"' EXIT
touch "$work/cookies"

request() {
  local want=$1 path=$2 status
  shift 2
  status=$(curl -sS --max-time 8 -b "$work/cookies" -c "$work/cookies" \
    -H 'Accept: application/json' -o "$work/body" -w '%{http_code}' "$@" "$origin$path")
  if [[ $status != "$want" ]]; then
    printf 'Unexpected status for %s: expected %s, got %s\n' "$path" "$want" "$status" >&2
    exit 1
  fi
}

csrf() {
  request 200 /api/v1/auth/csrf
  token=$(php -r '$v = json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR)["csrf_token"]; if (!is_string($v) || !preg_match("/^[a-zA-Z0-9]{40}$/D", $v)) exit(1); echo $v;' "$work/body")
}

request 200 /platform/sign-in
request 401 /platform/dashboard
php -r '$v = json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR); unset($v["authenticator_seed"]); echo json_encode($v, JSON_THROW_ON_ERROR);' "${fixtures[0]}" >"$work/login"
csrf
request 200 /api/v1/platform/auth/login -H "X-CSRF-TOKEN: $token" -H 'Content-Type: application/json' --data-binary "@$work/login"
request 403 /platform/dashboard
csrf
php -r 'require "backend/vendor/autoload.php"; $v = json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR); echo json_encode(["code" => (new PragmaRX\Google2FA\Google2FA)->getCurrentOtp($v["authenticator_seed"])], JSON_THROW_ON_ERROR);' "${fixtures[0]}" >"$work/factor"
request 204 /api/v1/auth/mfa/challenge -H "X-CSRF-TOKEN: $token" -H 'Content-Type: application/json' --data-binary "@$work/factor"
request 200 /platform/dashboard
csrf
request 204 /api/v1/auth/logout -X POST -H "X-CSRF-TOKEN: $token"
request 401 /platform/dashboard
echo 'PASS: real platform sign-in, password-only denial, authenticator MFA, dashboard, and logout.'
