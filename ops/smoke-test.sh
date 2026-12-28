#!/usr/bin/env bash
# Smoke test of the full stack (CI job `images`, or locally): starts ops/compose.yaml with throwaway
# secrets and checks the chain web -> app -> db, security headers, noindex, the database roles, the mail queue and
# the full sign-in flow (owner account, login, mandatory 2FA setup, 2FA challenge) through Caddy.
# The main run uses compose.yaml alone (own/shared topology); at the end web is recreated with
# compose.loopback.yaml, so the only host port (TUNNEL_MODE=loopback) is tested for real too.
# Usage: ops/smoke-test.sh <app-image> <web-image>
set -euo pipefail

APP_IMAGE="$1" WEB_IMAGE="$2"
OPS="$(cd "$(dirname "$0")" && pwd)"
WORK="$(mktemp -d)"
export STACK_NAME="smoke-$$" APP_IMAGE WEB_IMAGE SECRETS_DIR="$WORK/secrets"
export APP_URL=http://localhost APP_DOMAIN=localhost WEB_LOOPBACK_PORT="${WEB_LOOPBACK_PORT:-18099}"

mkdir -m 700 "$SECRETS_DIR"
printf 'base64:%s' "$(head -c 32 /dev/urandom | base64)" >"$SECRETS_DIR/app_key"
for s in db_superuser_password db_migrate_password db_app_password tunnel_token graph_client_secret github_token; do head -c 24 /dev/urandom | base64 | tr -d '/+=' >"$SECRETS_DIR/$s"; done
chmod 444 "$SECRETS_DIR"/*
# External sources (ADR 0018): an empty folder = no sources; the queue must start with it.
mkdir -m 755 "$SECRETS_DIR/external_sources"
# Update from the app (ADR 0046): next to secrets/, request writable for the app user (uid 82).
mkdir -p "$WORK/update/request" "$WORK/update/status"; chmod 777 "$WORK/update/request"; chmod 755 "$WORK/update/status"

compose() { docker compose -f "$OPS/compose.yaml" "$@"; }
compose_loopback() { docker compose -f "$OPS/compose.yaml" -f "$OPS/compose.loopback.yaml" "$@"; }
# The base config (TUNNEL_MODE own/shared) must never publish a host port; only the loopback override may.
base_config="$(docker compose -f "$OPS/compose.yaml" config --format json)"
if grep -q '"published"' <<<"$base_config"; then
  echo "SMOKE FAIL: compose.yaml publishes a host port" >&2; exit 1
fi
cleanup() {
  status=$?
  if [ $status -ne 0 ]; then compose logs --no-color --tail=80 || true; fi
  compose_loopback down -v --remove-orphans >/dev/null 2>&1 || true
  rm -rf "$WORK"
  exit $status
}
trap cleanup EXIT

fail() { echo "SMOKE FAIL: $*" >&2; exit 1; }
ok() { echo "ok - $*"; }

compose up -d --wait --wait-timeout 180
ok "stack is up and healthy"

# The folder of the light of the 3D house (ADR 0104) is shared by app and scheduler, both without root.
compose exec -T app sh -c 'echo x >/light/smoke' && compose exec -T scheduler rm /light/smoke || fail "/light is not shared between app and scheduler"
compose --profile light config --format json | grep -q '"network_mode": "none"' || fail "light has a network"
ok "folder for the light shared between app and scheduler"

# Instellingen → Versie compares the stack on the server with the one in the image: here they are the same.
compose exec -T app cmp /usr/share/dashboard/compose.yaml /run/ops/compose.yaml || fail "app cannot see ops/compose.yaml of the server"
ok "app sees the stack it runs in"

get() { compose exec -T web wget -S -qO- "http://127.0.0.1:8080$1" 2>&1; }

out="$(get /up)" || fail "/up"
ok "/up through Caddy and PHP-FPM"
compose exec -T web wget -q -O /dev/null "http://$STACK_NAME-web:8080/up" || fail "tunnel alias $STACK_NAME-web"
ok "tunnel alias $STACK_NAME-web (shared cloudflared)"
grep -qi 'x-robots-tag: noindex, nofollow' <<<"$out" || fail "X-Robots-Tag noindex missing"
grep -qi "content-security-policy: default-src 'self'" <<<"$out" || fail "CSP missing"
grep -qi 'x-frame-options: DENY' <<<"$out" || fail "X-Frame-Options missing"
ok "security headers and noindex"

# Capture first, then grep: `get | grep -q` can fail under pipefail when grep exits early (SIGPIPE).
expect() { local body; body="$(get "$1")" || fail "$3"; grep -qi -- "$2" <<<"$body" || fail "$3"; }
expect /api/status '"status":"ok"' "/api/status"
ok "/api/status"
expect / '<div id="app"' "SPA index.html"
expect /some/client/route '<div id="app"' "SPA history fallback"
ok "SPA and history fallback"
expect /robots.txt 'Disallow: /' "robots.txt"
ok "robots.txt disallows all"
# MCP connector (ADR 0019): metadata reachable through Caddy, /mcp refuses without a token.
expect /.well-known/oauth-protected-resource/mcp '"authorization_servers"' "OAuth protected-resource metadata"
expect /.well-known/oauth-authorization-server '"registration_endpoint"' "OAuth authorization-server metadata"
# POST (GET answers 405 by design). wget exits non-zero on a 401, so read the status line from its output instead.
mcp="$(compose exec -T web wget -S -qO- --header='Content-Type: application/json' --header='Accept: application/json, text/event-stream' --post-data='{"jsonrpc":"2.0","id":1,"method":"ping"}' http://127.0.0.1:8080/mcp 2>&1 || true)"
grep -q 'HTTP/1.1 401' <<<"$mcp" || fail "POST /mcp without a token must answer 401"
# The app generates its own token-signing key on first start (no host secret) and Passport can load it.
compose exec -T app sh -c 'test "$(stat -c %a storage/oauth/private.key)" = 600' || fail "app did not generate storage/oauth/private.key (0600)"
compose exec -T app php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php";
  $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
  echo openssl_pkey_get_public((string) config("passport.public_key")) ? "key-ok" : "key-bad";' | grep -q key-ok ||
  fail "Passport public key not derived from the generated key"
ok "MCP connector: OAuth metadata, 401 on /mcp, signing key generated by the app"

psql_as() { compose exec -T db psql -v ON_ERROR_STOP=1 -qtA -U "$1" -d app -c "$2"; }
[ "$(psql_as postgres "SELECT count(*) FROM pg_roles WHERE rolname IN ('app','app_migrate') AND (rolsuper OR rolcreaterole OR rolcreatedb)")" = 0 ] ||
  fail "app roles have elevated rights"
psql_as app 'SELECT count(*) FROM migrations' >/dev/null || fail "app cannot read tables"
# Default privileges must give app DML on tables that app_migrate created (sessions, cache, jobs).
psql_as app "INSERT INTO cache (key, value, expiration) VALUES ('smoke', 'x', 0); UPDATE cache SET value = 'y' WHERE key = 'smoke'; DELETE FROM cache WHERE key = 'smoke'" >/dev/null ||
  fail "app cannot write rows"
if psql_as app 'CREATE TABLE smoke_should_fail (id int)' >/dev/null 2>&1; then fail "app can create tables"; fi
if psql_as app 'DROP TABLE migrations' >/dev/null 2>&1; then fail "app can drop tables"; fi
# Audit log is append-only for app (migration 0006).
psql_as app "INSERT INTO audit_log (id, event, occurred_at) VALUES (gen_random_uuid(), 'smoke', now())" >/dev/null ||
  fail "app cannot write audit_log"
if psql_as app "UPDATE audit_log SET event = 'x'" >/dev/null 2>&1; then fail "app can update audit_log"; fi
if psql_as app 'DELETE FROM audit_log' >/dev/null 2>&1; then fail "app can delete audit_log"; fi
ok "database roles: app has DML only, nobody is superuser, audit_log append-only"

# Default mail setup (log mailer, no MAIL_FROM_ADDRESS): a queued mail must be processed, not end in failed_jobs.
compose exec -T queue php artisan mail:test smoke@example.test >/dev/null || fail "mail:test failed"
for _ in $(seq 1 20); do [ "$(psql_as postgres 'SELECT count(*) FROM jobs')" = 0 ] && break; sleep 1; done
[ "$(psql_as postgres 'SELECT count(*) FROM jobs')" = 0 ] || fail "queued mail was not processed"
[ "$(psql_as postgres 'SELECT count(*) FROM failed_jobs')" = 0 ] || fail "queued mail failed (see failed_jobs)"
ok "queued mail is processed by the queue worker with the default log mailer"

# Full sign-in flow through Caddy as a browser would do it (audit M0-07). curl runs in its own container on the
# internal `web` network; the URL uses host "localhost" so curl sends the Secure session cookies over plain HTTP
# (localhost is a secure context) and Sanctum treats the request as stateful (SANCTUM_STATEFUL_DOMAINS=localhost).
CURL_IMAGE=curlimages/curl:8.23.0@sha256:3fb7e13e5d179a845c97d78204f3f1064d1907037f26a3ebf91710571151fd93
mkdir -m 777 "$WORK/jar"
# A build file that is gone is a plain 404, never index.html under its name (a browser would keep that for a year).
# With curl: the wget of the image stops at the status line of a 404, before the headers.
gone="$(docker run --rm --network "${STACK_NAME}_web" "$CURL_IMAGE" -sS -D - -o /dev/null http://web:8080/assets/gone-123.js)" ||
  fail "GET /assets/gone-123.js"
grep -q '^HTTP/1.1 404' <<<"$gone" || fail "/assets/ of an older build must answer 404: $gone"
grep -qi '^cache-control: no-store' <<<"$gone" || fail "a missing asset must not be kept: $gone"
ok "missing asset is a 404 that is not kept"
OWNER=owner@example.test OWNER_PW="smoke-$(head -c 12 /dev/urandom | base64 | tr -d '/+=')"
printf '%s\n' "$OWNER_PW" | compose exec -T queue php artisan auth:create-owner "$OWNER" --password-stdin >/dev/null ||
  fail "auth:create-owner"
if printf '%s\n' "$OWNER_PW" | compose exec -T queue php artisan auth:create-owner second@example.test --password-stdin >/dev/null 2>&1; then
  fail "a second account could be created"
fi
ok "owner account created once via the CLI"

# api <method> <path> [json]: prints the body, then the status code on the last line.
api() {
  local xsrf
  xsrf="$(awk '$6 == "XSRF-TOKEN" { print $7 }' "$WORK/jar/cookies" 2>/dev/null || true)"
  xsrf="$(printf '%b' "${xsrf//%/\\x}")" # URL-decode (the cookie value is percent-encoded)
  docker run --rm --network "${STACK_NAME}_web" -v "$WORK/jar:/jar" "$CURL_IMAGE" -sS \
    --connect-to localhost:80:web:8080 -b /jar/cookies -c /jar/cookies \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H 'Origin: http://localhost' -H 'Referer: http://localhost/' -H "X-XSRF-TOKEN: $xsrf" \
    -X "$1" ${3:+--data "$3"} -w '\n%{http_code}' "http://localhost$2"
}
# expect_api <status> <method> <path> [json]: fails unless the status matches; the body lands in $body.
expect_api() {
  local want="$1" out; shift
  out="$(api "$@")" || fail "$1 $2: curl failed"
  body="$(sed '$d' <<<"$out")"
  [ "$(tail -n1 <<<"$out")" = "$want" ] || fail "$1 $2: expected $want, got $(tail -n1 <<<"$out"): $body"
}
totp() { compose exec -T app php -r 'require "vendor/autoload.php"; echo (new PragmaRX\Google2FA\Google2FA())->getCurrentOtp($argv[1]);' "$1"; }

expect_api 204 GET /sanctum/csrf-cookie
expect_api 422 POST /api/auth/login "{\"email\":\"$OWNER\",\"password\":\"wrong-password-123\"}"
expect_api 200 POST /api/auth/login "{\"email\":\"$OWNER\",\"password\":\"$OWNER_PW\"}"
grep -q '"two_factor":false' <<<"$body" || fail "login without 2FA should say two_factor false: $body"
expect_api 200 GET /api/me
grep -q '"two_factor_enabled":false' <<<"$body" || fail "/api/me before 2FA: $body"
ok "login through Caddy with CSRF and Secure session cookies"

expect_api 201 POST /api/auth/user/confirm-password "{\"password\":\"$OWNER_PW\"}"
expect_api 200 POST /api/auth/user/two-factor-authentication
expect_api 200 GET /api/auth/user/two-factor-qr-code
secret="$(grep -o 'secret=[A-Z2-7]*' <<<"$body" | head -n1 | cut -d= -f2)"
[ -n "$secret" ] || fail "no TOTP secret in the QR code response"
expect_api 422 POST /api/auth/user/confirmed-two-factor-authentication '{"code":"000000"}'
expect_api 200 POST /api/auth/user/confirmed-two-factor-authentication "{\"code\":\"$(totp "$secret")\"}"
expect_api 200 GET /api/auth/user/two-factor-recovery-codes
recovery="$(grep -o '"[A-Za-z0-9]\{10\}-[A-Za-z0-9]\{10\}"' <<<"$body" | head -n1 | tr -d '"')"
[ -n "$recovery" ] || fail "no recovery codes: $body"
ok "2FA set up: password confirmation, QR secret, TOTP confirmation, recovery codes"

expect_api 204 POST /api/auth/logout
expect_api 401 GET /api/me
expect_api 204 GET /sanctum/csrf-cookie
expect_api 200 POST /api/auth/login "{\"email\":\"$OWNER\",\"password\":\"$OWNER_PW\"}"
grep -q '"two_factor":true' <<<"$body" || fail "login with 2FA should say two_factor true: $body"
expect_api 401 GET /api/me
expect_api 204 POST /api/auth/two-factor-challenge "{\"recovery_code\":\"$recovery\"}"
expect_api 200 GET /api/me
grep -q '"two_factor_enabled":true' <<<"$body" || fail "/api/me after the 2FA challenge: $body"
ok "logout, login with 2FA challenge (recovery code), signed in"

compose_loopback up -d --no-deps --wait --wait-timeout 60 web
curl -fsS -o /dev/null --max-time 10 "http://127.0.0.1:$WEB_LOOPBACK_PORT/up" || fail "loopback port $WEB_LOOPBACK_PORT from the host"
compose_loopback exec -T web wget -q -O /dev/null "http://$STACK_NAME-web:8080/up" || fail "tunnel alias lost with the loopback override"
ok "loopback port 127.0.0.1:$WEB_LOOPBACK_PORT from the host, tunnel alias kept (TUNNEL_MODE=loopback)"

echo "SMOKE OK"
