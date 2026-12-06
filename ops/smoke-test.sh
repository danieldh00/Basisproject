#!/usr/bin/env bash
# Smoke test of the full stack (CI job `images`, or locally): starts ops/compose.yaml with throwaway
# secrets and checks the chain web -> app -> db, security headers, noindex and the database roles.
# Usage: ops/smoke-test.sh <app-image> <web-image>
set -euo pipefail

APP_IMAGE="$1" WEB_IMAGE="$2"
OPS="$(cd "$(dirname "$0")" && pwd)"
WORK="$(mktemp -d)"
export STACK_NAME="smoke-$$" APP_IMAGE WEB_IMAGE SECRETS_DIR="$WORK/secrets"
export APP_URL=http://localhost APP_DOMAIN=localhost

mkdir -m 700 "$SECRETS_DIR"
printf 'base64:%s' "$(head -c 32 /dev/urandom | base64)" >"$SECRETS_DIR/app_key"
for s in db_superuser_password db_migrate_password db_app_password tunnel_token graph_client_secret; do head -c 24 /dev/urandom | base64 | tr -d '/+=' >"$SECRETS_DIR/$s"; done
chmod 444 "$SECRETS_DIR"/*

compose() { docker compose -f "$OPS/compose.yaml" "$@"; }
cleanup() {
  status=$?
  if [ $status -ne 0 ]; then compose logs --no-color --tail=80 || true; fi
  compose down -v --remove-orphans >/dev/null 2>&1 || true
  rm -rf "$WORK"
  exit $status
}
trap cleanup EXIT

fail() { echo "SMOKE FAIL: $*" >&2; exit 1; }
ok() { echo "ok - $*"; }

compose up -d --wait --wait-timeout 180
ok "stack is up and healthy"

get() { compose exec -T web wget -S -qO- "http://127.0.0.1:8080$1" 2>&1; }

out="$(get /up)" || fail "/up"
ok "/up through Caddy and PHP-FPM"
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

echo "SMOKE OK"
