#!/usr/bin/env bash
# Servertaak 0002 — stack bijwerken naar de nieuwste images van zijn kanaal.
# Doel:      kanaal-tag (master of stable) oplossen naar een digest; bij een nieuwe digest: pull,
#            migraties (service migrate), herstart en healthcheck. Faalt de start, dan terug naar
#            de vorige digests.
# Gebruik:   ops/servertaken/0002-stack-bijwerken.sh <dashboard-test|dashboard-prod> [--force]
#            Draait ook automatisch via dashboard-update@<stack>.timer (ops/systemd/).
# Vereist:   0001 uitgevoerd en .env ingevuld; root (de stackmap en .env zijn alleen voor root leesbaar).
# Idempotent: zonder nieuwe digest gebeurt er niets. Mislukte digests (images.failed.env) worden
#            overgeslagen tot --force of een nieuwere image; de run faalt dan zichtbaar.
# Let op:    migraties gaan alleen vooruit. Een teruggerolde image draait op het nieuwe schema;
#            migraties zijn daarom altijd achterwaarts compatibel (docs/WERKWIJZE.md, skill /nieuwe-migratie).
set -euo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
FORCE="${2:-}"
[[ -z "$FORCE" || "$FORCE" == --force ]] || die "onbekende optie: $FORCE (alleen --force)"
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker flock
[ -f "$STACK_DIR/.env" ] || die "$STACK_DIR/.env ontbreekt; draai eerst 0001"
exec 9>"$STACK_DIR/.update.lock"
flock -n 9 || { log "andere update loopt al"; exit 0; }
require_disk

IMAGE_CHANNEL="$(env_get IMAGE_CHANNEL "$STACK_DIR/.env")"
APP_IMAGE_REPO="$(env_get APP_IMAGE_REPO "$STACK_DIR/.env")"
WEB_IMAGE_REPO="$(env_get WEB_IMAGE_REPO "$STACK_DIR/.env")"
[[ "$IMAGE_CHANNEL" =~ ^(master|stable)$ ]] || die "IMAGE_CHANNEL moet master of stable zijn"
[ -n "$APP_IMAGE_REPO" ] && [ -n "$WEB_IMAGE_REPO" ] || die "APP_IMAGE_REPO/WEB_IMAGE_REPO ontbreken in .env"
APP_URL="$(env_get APP_URL "$STACK_DIR/.env")"; APP_DOMAIN="$(env_get APP_DOMAIN "$STACK_DIR/.env")"
[[ -n "$APP_URL" && -n "$APP_DOMAIN" && "$APP_URL$APP_DOMAIN" != *'<hostnaam>'* ]] || die "vul APP_URL en APP_DOMAIN in $STACK_DIR/.env in"
[ -s "$STACK_DIR/secrets/tunnel_token" ] || die "secrets/tunnel_token ontbreekt of is leeg (ops/README.md)"
# Stacks created before mail existed: compose needs the file, an empty one keeps mail on `log`.
optional_secret graph_client_secret

# errexit does not apply inside $(...): a failed pull must not fall back to the stale local tag.
resolve() {
  docker pull --quiet "$1:$IMAGE_CHANNEL" >/dev/null || return 1
  docker image inspect --format '{{index .RepoDigests 0}}' "$1:$IMAGE_CHANNEL"
}
new_app="$(resolve "$APP_IMAGE_REPO")" || die "pull van $APP_IMAGE_REPO:$IMAGE_CHANNEL mislukt"
new_web="$(resolve "$WEB_IMAGE_REPO")" || die "pull van $WEB_IMAGE_REPO:$IMAGE_CHANNEL mislukt"
new_env="APP_IMAGE=$new_app"$'\n'"WEB_IMAGE=$new_web"

# Images that failed before are not retried every run; the unit stays failed so it is visible
# (systemctl --failed, monitoring). Retry with --force, or wait for a newer image.
if [ "$FORCE" != --force ] && [ "$new_env" = "$(cat "$STACK_DIR/images.failed.env" 2>/dev/null)" ]; then
  die "deze images zijn eerder mislukt; overgeslagen (gebruik --force om opnieuw te proberen)"
fi

if [ "$FORCE" != --force ] && [ "$new_env" = "$(cat "$STACK_DIR/images.env" 2>/dev/null)" ]; then
  log "geen nieuwe images ($IMAGE_CHANNEL)"
  exit 0
fi

# Keep the last good version: only move images.env aside when the images really change
# (a --force on the same digests must not overwrite images.prev.env).
if [ "$new_env" != "$(cat "$STACK_DIR/images.env" 2>/dev/null)" ]; then
  cp "$STACK_DIR/images.env" "$STACK_DIR/images.prev.env" 2>/dev/null || true
fi
printf '%s\n' "$new_env" >"$STACK_DIR/images.env"
log "nieuw: ${new_app##*@} / ${new_web##*@}"

if compose --profile tunnel up -d --remove-orphans --wait --wait-timeout 240; then
  log "bijgewerkt en gezond"
  rm -f "$STACK_DIR/images.failed.env"
  # Keep the previous images local for a rollback without the registry: a local tag stops
  # `image prune` (which looks at creation date, not pull date) from removing them.
  for key in APP_IMAGE WEB_IMAGE; do
    ref="$(env_get "$key" "$STACK_DIR/images.prev.env" 2>/dev/null || true)"
    [ -z "$ref" ] || docker tag "$ref" "${ref%@*}:prev-$STACK" || log "kon $ref niet als prev taggen"
  done
  docker image prune -f --filter "until=168h" >/dev/null
  exit 0
fi

log "start mislukt; terug naar vorige images"
printf '%s\n' "$new_env" >"$STACK_DIR/images.failed.env"
compose logs --no-color --tail=100 || true
if [ -s "$STACK_DIR/images.prev.env" ]; then
  cp "$STACK_DIR/images.prev.env" "$STACK_DIR/images.env"
  compose --profile tunnel up -d --remove-orphans --wait --wait-timeout 240 || die "ook terugrollen mislukt"
  die "update mislukt, vorige versie draait weer"
fi
die "update mislukt en er is geen vorige versie"
