#!/usr/bin/env bash
# Tests servertaak 0002 with a fake `docker` on PATH. Run: bash ops/servertaken/tests/0002.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
TASK="$HERE/../0002-stack-bijwerken.sh"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT

export DASHBOARD_ROOT="$WORK/root" FAKE_STATE="$WORK/state"
STACK_DIR="$DASHBOARD_ROOT/dashboard-test"
mkdir -p "$STACK_DIR/repo/ops" "$STACK_DIR/secrets" "$WORK/bin" "$FAKE_STATE"
echo tok >"$STACK_DIR/secrets/tunnel_token"
touch "$STACK_DIR/repo/ops/compose.yaml" "$STACK_DIR/images.env"
cat >"$STACK_DIR/.env" <<'ENV'
STACK_NAME=dashboard-test
IMAGE_CHANNEL=master
APP_IMAGE_REPO=ghcr.io/x/app
WEB_IMAGE_REPO=ghcr.io/x/web
ROBOTS_TAG="noindex, nofollow"
APP_URL=https://<hostnaam>
ENV

# Fake docker: digest comes from $FAKE_STATE/digest, `compose up` fails when $FAKE_STATE/fail exists.
cat >"$WORK/bin/docker" <<'SH'
#!/usr/bin/env bash
case "$1" in
  pull) exit 0 ;;
  image) echo "${@: -1}@sha256:$(cat "$FAKE_STATE/digest")" | sed 's/:master@/@/' ;;
  compose) if [[ " $* " == *" up "* ]]; then echo up >>"$FAKE_STATE/ups"; [ ! -e "$FAKE_STATE/fail" ] || exit 1; fi; exit 0 ;;
  *) exit 0 ;;
esac
SH
chmod +x "$WORK/bin/docker"
export PATH="$WORK/bin:$PATH"
run() { bash "$TASK" dashboard-test "$@" >"$WORK/out" 2>&1; }
ups() { wc -l <"$FAKE_STATE/ups" 2>/dev/null | tr -d ' ' || echo 0; }
pass() { echo "ok - $*"; }
fail() { echo "not ok - $*"; cat "$WORK/out"; exit 1; }


echo aaa >"$FAKE_STATE/digest"
run || fail "first update"; grep -q 'sha256:aaa' "$STACK_DIR/images.env" || fail "digest written"; pass "first update writes digests"
n=$(ups); run || fail "no-op"; [ "$(ups)" = "$n" ] || fail "no-op must not restart"; pass "same digest is a no-op"

echo bbb >"$FAKE_STATE/digest"; touch "$FAKE_STATE/fail"
if run; then fail "broken update must fail"; fi
grep -q 'sha256:aaa' "$STACK_DIR/images.env" || fail "rolled back"; grep -q 'sha256:bbb' "$STACK_DIR/images.failed.env" || fail "failed recorded"
pass "broken update rolls back and is recorded"
n=$(ups); if run; then fail "known broken must fail"; fi; [ "$(ups)" = "$n" ] || fail "known broken must not restart"
pass "known broken digest is skipped and fails visibly"

rm "$FAKE_STATE/fail"; run --force || fail "force"; grep -q 'sha256:bbb' "$STACK_DIR/images.env" || fail "forced"
[ ! -e "$STACK_DIR/images.failed.env" ] || fail "failed file cleared"; pass "--force retries and clears the failure"

touch "$FAKE_STATE/fail"; if run --force; then fail "forced broken must fail"; fi
grep -q 'sha256:aaa' "$STACK_DIR/images.prev.env" || fail "prev kept";
rm "$FAKE_STATE/fail"; pass "--force on the same digests keeps the previous good version"

sed -i 's/^IMAGE_CHANNEL=.*/IMAGE_CHANNEL=evil;rm/' "$STACK_DIR/.env"
if run; then fail "invalid channel"; fi; pass "invalid IMAGE_CHANNEL is refused"
echo "all 0002 tests passed"
