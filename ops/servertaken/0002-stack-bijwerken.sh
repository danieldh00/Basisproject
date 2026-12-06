#!/usr/bin/env bash
# Servertaak 0002 — stack bijwerken naar de nieuwste images van zijn kanaal.
# Doel:      kanaal-tag (master of stable) oplossen naar een digest; bij een nieuwe digest: pull,
#            migraties (service migrate), herstart en healthcheck. Faalt de start, dan terug naar
#            de vorige digests.
# Gebruik:   ops/servertaken/0002-stack-bijwerken.sh <dashboard-test|dashboard-prod> [--force]
#            Draait ook automatisch via dashboard-update@<stack>.timer (ops/systemd/).
# Vereist:   0001 uitgevoerd en .env ingevuld; root of lid van de docker-groep.
# Idempotent: zonder nieuwe digest gebeurt er niets.
# Let op:    migraties gaan alleen vooruit. Een teruggerolde image draait op het nieuwe schema;
#            migraties zijn daarom altijd achterwaarts compatibel (docs/WERKWIJZE.md).
set -euo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
FORCE="${2:-}"
require_cmd docker flock
[ -f "$STACK_DIR/.env" ] || die "$STACK_DIR/.env ontbreekt; draai eerst 0001"
exec 9>"$STACK_DIR/.update.lock"
flock -n 9 || { log "andere update loopt al"; exit 0; }
require_disk

# shellcheck disable=SC1091
set -a; source "$STACK_DIR/.env"; set +a
[ -n "${TUNNEL_TOKEN:-}" ] || die "TUNNEL_TOKEN ontbreekt in .env"

resolve() {
  docker pull --quiet "$1:$IMAGE_CHANNEL" >/dev/null
  docker image inspect --format '{{index .RepoDigests 0}}' "$1:$IMAGE_CHANNEL"
}
new_app="$(resolve "$APP_IMAGE_REPO")"
new_web="$(resolve "$WEB_IMAGE_REPO")"
new_env="APP_IMAGE=$new_app"$'\n'"WEB_IMAGE=$new_web"

if [ "$FORCE" != --force ] && [ "$new_env" = "$(cat "$STACK_DIR/images.env" 2>/dev/null)" ]; then
  log "geen nieuwe images ($IMAGE_CHANNEL)"
  exit 0
fi

cp "$STACK_DIR/images.env" "$STACK_DIR/images.prev.env" 2>/dev/null || true
printf '%s\n' "$new_env" >"$STACK_DIR/images.env"
log "nieuw: ${new_app##*@} / ${new_web##*@}"

if compose --profile tunnel up -d --remove-orphans --wait --wait-timeout 240; then
  log "bijgewerkt en gezond"
  docker image prune -f --filter "until=168h" >/dev/null
  exit 0
fi

log "start mislukt; terug naar vorige images"
compose logs --no-color --tail=100 || true
if [ -s "$STACK_DIR/images.prev.env" ]; then
  cp "$STACK_DIR/images.prev.env" "$STACK_DIR/images.env"
  compose --profile tunnel up -d --remove-orphans --wait --wait-timeout 240 || die "ook terugrollen mislukt"
  die "update mislukt, vorige versie draait weer"
fi
die "update mislukt en er is geen vorige versie"
