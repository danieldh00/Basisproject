#!/usr/bin/env bash
# Lets the light image compute an invented room, held back as on the server. usage: ops/docker/light/tests/smoke.sh <image>
set -euo pipefail
IMAGE="$1" HERE="$(cd "$(dirname "$0")" && pwd)" VOLUME="light-smoke-$$"
trap 'docker volume rm -f "$VOLUME" >/dev/null' EXIT
run() { docker run --rm --init --network none --read-only --cap-drop ALL --security-opt no-new-privileges --cpus 2 --memory 2g --tmpfs /tmp -v "$VOLUME:/light" -v "$HERE:/tests:ro" "$IMAGE" "$@"; }
run python /tests/make_job.py /light/kamer >/dev/null
run nice -n 19 python /opt/light/worker.py --once
run python /tests/check_result.py /light/kamer
# A damaged package is refused and does not stop the worker.
run sh -c 'mkdir -p /light/kapot/abc && echo x >/light/kapot/abc/part-000 && echo "{\"parts\":1}" >/light/kapot/abc/job.json'
if run python /opt/light/worker.py --once 2>/dev/null; then echo "FAIL: a damaged package was accepted" >&2; exit 1; fi
run grep -q '"state": "failed"' /light/kapot/abc/status.json
echo "LIGHT SMOKE OK"
