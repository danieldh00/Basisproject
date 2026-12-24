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
#            Ook "Nu updaten" in het dashboard (ADR 0046): de app zet update/request/request.json neer, de
#            systemd-path-unit dashboard-update@<stack>.path start deze taak. De aanvraag wordt niet vertrouwd:
#            alleen het bestaan telt, plus een ja/nee "force" (eerder mislukte images nog eens proberen).
#            De voortgang gaat naar update/status/run.json (alleen deze taak schrijft daar; de app leest).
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

# --- Update vanuit de app (ADR 0046) ---
# update/request is van de app (www-data, uid 82; alleen daar schrijft de app), update/status van root.
UPDATE_DIR="$STACK_DIR/update"
install -d -m 0755 "$UPDATE_DIR" "$UPDATE_DIR/status"
install -d -m 0750 "$UPDATE_DIR/request"
chown 82:82 "$UPDATE_DIR/request" 2>/dev/null || log "waarschuwing: kon update/request niet aan uid 82 geven" >&2
REQUEST_FILE="$UPDATE_DIR/request/request.json"
REQUESTED=
# Altijd weghalen vóór alles wat kan falen: blijft de aanvraag staan, dan start de path-unit steeds opnieuw.
if [ -e "$REQUEST_FILE" ] || [ -L "$REQUEST_FILE" ]; then
  if [ -f "$REQUEST_FILE" ] && [ ! -L "$REQUEST_FILE" ]; then
    REQUESTED=1
    if [ "$(stat -c %s "$REQUEST_FILE")" -le 1024 ] && grep -qE '"force"[[:space:]]*:[[:space:]]*true' "$REQUEST_FILE"; then FORCE=--force; fi
  fi
  rm -f "$REQUEST_FILE"
  [ -z "$REQUESTED" ] || log "aanvraag vanuit de app ontvangen${FORCE:+ (opnieuw proberen)}"
fi

exec 9>"$STACK_DIR/.update.lock"
if ! flock -n 9; then
  [ -n "$REQUESTED" ] || { log "andere update loopt al"; exit 0; }
  # De aanvraag is al weg, dus hier stoppen zou de klik in de app verliezen: wacht tot de andere update klaar is.
  log "andere update loopt al; de aanvraag wacht daarop"
  flock -w "${LOCK_WAIT_SECONDS:-900}" 9 || die "andere update duurt te lang; vraag de update opnieuw aan"
fi

# Voortgang voor de app (update/status/run.json). Alleen vaste teksten, nooit invoer van buiten. Geschreven via een
# tijdelijk bestand en mv, zodat de app nooit een half bestand leest. Een run zonder nieuwe images (timer) schrijft niets.
RUN_STATE=; RUN_STARTED=; RUN_FAIL="De update is onderbroken. Controleer de server."
RUN_TRIGGER=timer; [ -z "$REQUESTED" ] || RUN_TRIGGER=aanvraag
run_put() { # <bezig|geslaagd|mislukt|ongewijzigd> <ophalen|starten|terugzetten|klaar> <tekst>
  local tmp finished=
  RUN_STATE="$1"
  [ -n "$RUN_STARTED" ] || RUN_STARTED="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
  [ "$1" = bezig ] || finished="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
  tmp="$(mktemp "$UPDATE_DIR/status/.run.XXXXXX")"
  printf '{"state":"%s","step":"%s","trigger":"%s","startedAt":"%s","finishedAt":"%s","message":"%s"}\n' \
    "$1" "$2" "$RUN_TRIGGER" "$RUN_STARTED" "$finished" "$3" >"$tmp"
  chmod 0644 "$tmp"
  mv -f "$tmp" "$UPDATE_DIR/status/run.json"
}
# Een stop midden in een lopende update telt als mislukt, met de laatst gezette melding.
on_exit() { [ "$RUN_STATE" != bezig ] || run_put mislukt klaar "$RUN_FAIL" || true; }
trap on_exit EXIT
[ -z "$REQUESTED" ] || { RUN_FAIL="Nieuwe versie ophalen mislukt. Probeer het later opnieuw."; run_put bezig ophalen "Nieuwe versie wordt opgehaald."; }

# Units van de update (timer en aanvraag-path) bijhouden vanuit de repo: na één keer 0003 komen wijzigingen hier vanzelf.
# Best effort: een mislukking hier mag de update zelf niet tegenhouden.
SYSTEMD_DIR="${SYSTEMD_DIR:-/etc/systemd/system}"
ensure_units() {
  [ -d "$SYSTEMD_DIR" ] && command -v systemctl >/dev/null 2>&1 || return 0
  local unit changed=
  for unit in dashboard-update@.service dashboard-update@.timer dashboard-update@.path; do
    [ -f "$REPO_DIR/ops/systemd/$unit" ] || continue
    cmp -s "$REPO_DIR/ops/systemd/$unit" "$SYSTEMD_DIR/$unit" ||
      { install -m 0644 "$REPO_DIR/ops/systemd/$unit" "$SYSTEMD_DIR/$unit" && changed=1; }
  done
  [ -z "$changed" ] || systemctl daemon-reload
  systemctl is-enabled --quiet "dashboard-update@$STACK.path" 2>/dev/null ||
    { systemctl enable --now "dashboard-update@$STACK.path" >/dev/null 2>&1 && log "aanvraag-unit dashboard-update@$STACK.path actief"; }
}
ensure_units || log "waarschuwing: update-units bijwerken mislukt" >&2

require_disk

IMAGE_CHANNEL="$(env_get IMAGE_CHANNEL "$STACK_DIR/.env")"
APP_IMAGE_REPO="$(env_get APP_IMAGE_REPO "$STACK_DIR/.env")"
WEB_IMAGE_REPO="$(env_get WEB_IMAGE_REPO "$STACK_DIR/.env")"
[[ "$IMAGE_CHANNEL" =~ ^(master|stable)$ ]] || die "IMAGE_CHANNEL moet master of stable zijn"
[ -n "$APP_IMAGE_REPO" ] && [ -n "$WEB_IMAGE_REPO" ] || die "APP_IMAGE_REPO/WEB_IMAGE_REPO ontbreken in .env"
APP_URL="$(env_get APP_URL "$STACK_DIR/.env")"; APP_DOMAIN="$(env_get APP_DOMAIN "$STACK_DIR/.env")"
[[ -n "$APP_URL" && -n "$APP_DOMAIN" && "$APP_URL$APP_DOMAIN" != *'<hostnaam>'* ]] || die "vul APP_URL en APP_DOMAIN in $STACK_DIR/.env in"
TUNNEL_MODE="$(env_get TUNNEL_MODE "$STACK_DIR/.env")"; TUNNEL_MODE="${TUNNEL_MODE:-own}"
SHARED_CLOUDFLARED="$(env_get SHARED_CLOUDFLARED_CONTAINER "$STACK_DIR/.env")"
case "$TUNNEL_MODE" in
  own)
    [ -s "$STACK_DIR/secrets/tunnel_token" ] || die "secrets/tunnel_token ontbreekt of is leeg (ops/README.md)"
    PROFILE=(--profile tunnel) ;;
  shared)
    [[ "$SHARED_CLOUDFLARED" =~ ^[A-Za-z0-9][A-Za-z0-9_.-]*$ ]] || die "SHARED_CLOUDFLARED_CONTAINER ontbreekt of is ongeldig in .env"
    PROFILE=() ;;
  loopback)
    [[ "$(env_get WEB_LOOPBACK_PORT "$STACK_DIR/.env")" =~ ^[0-9]{4,5}$ ]] || die "WEB_LOOPBACK_PORT ontbreekt of is ongeldig in .env"
    COMPOSE_OVERRIDES=(-f "$REPO_DIR/ops/compose.loopback.yaml")
    PROFILE=() ;;
  *) die "TUNNEL_MODE moet own, shared of loopback zijn" ;;
esac

# Stacks created before mail existed: compose needs the file, an empty one keeps mail on `log`.
optional_secret graph_client_secret
optional_secret github_token
optional_secret_dir external_sources
# compose.yaml declares tunnel_token at top level; shared/loopback never write it (own still requires it non-empty).
[ "$TUNNEL_MODE" = own ] || optional_secret tunnel_token

# A detected mode switch forces a `compose up` even without new images (web needs the new port/alias).
MODE_SWITCHED=
# Switching from own to shared/loopback: --remove-orphans skips services of a disabled profile, so the
# stack's own cloudflared would keep running with the old token. Remove it explicitly.
if [ "$TUNNEL_MODE" != own ]; then
  old_cf="$(docker ps -aq --filter "label=com.docker.compose.project=$STACK" --filter label=com.docker.compose.service=cloudflared)"
  if [ -n "$old_cf" ]; then
    # shellcheck disable=SC2086 # one id per word
    docker rm -f $old_cf >/dev/null && log "eigen cloudflared van $STACK verwijderd (TUNNEL_MODE=$TUNNEL_MODE)"
    MODE_SWITCHED=1
  fi
fi

# Switching from shared to own/loopback: detach the shared cloudflared again, otherwise it keeps the stack's
# tunnel network in use (blocks recreating or removing it). Best effort: the stack works either way.
if [ "$TUNNEL_MODE" != shared ] && [[ "$SHARED_CLOUDFLARED" =~ ^[A-Za-z0-9][A-Za-z0-9_.-]*$ ]] &&
   docker container inspect --format '{{range $k, $v := .NetworkSettings.Networks}}{{$k}} {{end}}' "$SHARED_CLOUDFLARED" 2>/dev/null |
     tr ' ' '\n' | grep -qx "${STACK}_tunnel"; then
  if docker network disconnect "${STACK}_tunnel" "$SHARED_CLOUDFLARED" >/dev/null 2>&1; then
    log "cloudflared-container '$SHARED_CLOUDFLARED' losgekoppeld van ${STACK}_tunnel (TUNNEL_MODE=$TUNNEL_MODE)"
    MODE_SWITCHED=1
  else
    log "waarschuwing: kon '$SHARED_CLOUDFLARED' niet loskoppelen van ${STACK}_tunnel" >&2
  fi
fi

# Switching from loopback to own/shared: web still publishes its 127.0.0.1 port until it is recreated.
if [ "$TUNNEL_MODE" != loopback ] &&
   [ -n "$(docker ps -q --filter "label=com.docker.compose.project=$STACK" --filter label=com.docker.compose.service=web --filter publish=8080)" ]; then
  log "web publiceert nog een hostpoort terwijl TUNNEL_MODE=$TUNNEL_MODE; web wordt opnieuw aangemaakt"
  MODE_SWITCHED=1
fi

# TUNNEL_MODE=shared: keep the existing cloudflared container attached to this stack's tunnel network.
# Runs on every timer tick, so it heals itself when that container is recreated. Returns 1 on failure
# and lets the caller decide (a failed attachment must not skip tagging or hide a rollback message).
ensure_tunnel() {
  [ "$TUNNEL_MODE" = shared ] || return 0
  local net="${STACK}_tunnel"
  docker network inspect "$net" >/dev/null 2>&1 || return 0
  docker container inspect "$SHARED_CLOUDFLARED" >/dev/null 2>&1 ||
    { log "FOUT: cloudflared-container '$SHARED_CLOUDFLARED' bestaat niet (SHARED_CLOUDFLARED_CONTAINER in .env)" >&2; return 1; }
  if ! docker container inspect --format '{{range $k, $v := .NetworkSettings.Networks}}{{$k}} {{end}}' "$SHARED_CLOUDFLARED" |
       tr ' ' '\n' | grep -qx "$net"; then
    docker network connect "$net" "$SHARED_CLOUDFLARED" ||
      { log "FOUT: kon '$SHARED_CLOUDFLARED' niet aan $net koppelen" >&2; return 1; }
    log "cloudflared-container '$SHARED_CLOUDFLARED' gekoppeld aan $net"
  fi
}

# Heal the shared tunnel first: a failed pull or a pending failed update must not keep it detached.
ensure_tunnel || log "waarschuwing: tunnelkoppeling mislukt, wordt na de update opnieuw geprobeerd" >&2

# errexit does not apply inside $(...): a failed pull must not fall back to the stale local tag.
resolve() {
  docker pull --quiet "$1:$IMAGE_CHANNEL" >/dev/null || return 1
  docker image inspect --format '{{index .RepoDigests 0}}' "$1:$IMAGE_CHANNEL"
}
# Licht van de kamers in het 3D-huis (ADR 0103): een eigen container die deze taak los van de rest bijhoudt. Best effort:
# wat hier misgaat houdt de update van de app nooit tegen. Hij mag driekwart van de processors gebruiken.
# De tag `light-1` (versie van het pakketformaat, niet van de app) staat bij het app-image, zodat er geen extra
# GHCR-package openbaar gemaakt hoeft te worden. Een gewone update onderbreekt het rekenen niet.
ensure_light() {
  local image="$APP_IMAGE_REPO:light-1" ref cpus
  grep -q '^  light:$' "$COMPOSE_FILE" || return 0
  [ -s "$STACK_DIR/images.env" ] || return 0
  docker pull --quiet "$image" >/dev/null 2>&1 || return 1
  ref="$(docker image inspect --format '{{index .RepoDigests 0}}' "$image")" || return 1
  cpus="$(awk -v n="$(nproc)" 'BEGIN { printf "%.2f", n * 0.75 }')"
  # Zonder wijziging doet `up` niets; is de container weg of gestopt, dan start hij weer.
  LIGHT_IMAGE="$ref" LIGHT_CPUS="$cpus" compose --profile light up -d --no-deps light >/dev/null 2>&1
}
light_or_warn() { ensure_light || log "waarschuwing: de container voor het licht van het 3D-huis is niet bijgewerkt" >&2; }

RUN_FAIL="Nieuwe versie ophalen mislukt. Probeer het later opnieuw."
new_app="$(resolve "$APP_IMAGE_REPO")" || die "pull van $APP_IMAGE_REPO:$IMAGE_CHANNEL mislukt"
new_web="$(resolve "$WEB_IMAGE_REPO")" || die "pull van $WEB_IMAGE_REPO:$IMAGE_CHANNEL mislukt"
new_env="APP_IMAGE=$new_app"$'\n'"WEB_IMAGE=$new_web"

# Images that failed before are not retried every run; the unit stays failed so it is visible
# (systemctl --failed, monitoring). Retry with --force, or wait for a newer image.
# A mode switch still runs `compose up`: otherwise the stack could be left without any tunnel.
if [ "$FORCE" != --force ] && [ -z "$MODE_SWITCHED" ] && [ "$new_env" = "$(cat "$STACK_DIR/images.failed.env" 2>/dev/null)" ]; then
  RUN_FAIL="Deze versie is eerder mislukt. Kies Opnieuw proberen om het nog eens te doen."
  die "deze images zijn eerder mislukt; overgeslagen (gebruik --force om opnieuw te proberen)"
fi

if [ "$FORCE" != --force ] && [ -z "$MODE_SWITCHED" ] && [ "$new_env" = "$(cat "$STACK_DIR/images.env" 2>/dev/null)" ]; then
  log "geen nieuwe images ($IMAGE_CHANNEL)"
  [ -z "$REQUESTED" ] || run_put ongewijzigd klaar "Je draait al de nieuwste versie."
  light_or_warn
  ensure_tunnel || exit 1
  exit 0
fi

# Keep the running images for a rollback without the registry: a local tag stops `image prune` (which looks at
# creation date, not pull date) from removing them. Done now, while they are still local, before the new images
# replace them; tagging afterwards failed with "No such image" once an old image had been pruned. Silent when absent.
for key in APP_IMAGE WEB_IMAGE; do
  ref="$(env_get "$key" "$STACK_DIR/images.env" 2>/dev/null || true)"
  [ -z "$ref" ] || [ "$ref" = "$(env_get "$key" "$STACK_DIR/images.failed.env" 2>/dev/null || true)" ] && continue
  docker image inspect "$ref" >/dev/null 2>&1 && docker tag "$ref" "${ref%@*}:prev-$STACK" || true
done

# Keep the last good version: only move images.env aside when the images really change
# (a --force on the same digests must not overwrite images.prev.env).
if [ "$new_env" != "$(cat "$STACK_DIR/images.env" 2>/dev/null)" ]; then
  cp "$STACK_DIR/images.env" "$STACK_DIR/images.prev.env" 2>/dev/null || true
fi
printf '%s\n' "$new_env" >"$STACK_DIR/images.env"
log "nieuw: ${new_app##*@} / ${new_web##*@}"

RUN_FAIL="Update mislukt en de huidige versie kon niet worden hersteld. Controleer de server."
run_put bezig starten "Nieuwe versie wordt gestart (migraties en herstart)."
if compose "${PROFILE[@]}" up -d --remove-orphans --wait --wait-timeout 240; then
  run_put geslaagd klaar "Bijgewerkt en gezond."
  log "bijgewerkt en gezond"
  rm -f "$STACK_DIR/images.failed.env"
  docker image prune -f --filter "until=168h" >/dev/null
  light_or_warn
  ensure_tunnel || die "stack bijgewerkt en gezond, maar de tunnelkoppeling is mislukt (zie hierboven)"
  exit 0
fi

log "start mislukt; terug naar vorige images"
printf '%s\n' "$new_env" >"$STACK_DIR/images.failed.env"
compose logs --no-color --tail=100 || true
if [ -s "$STACK_DIR/images.prev.env" ]; then
  cp "$STACK_DIR/images.prev.env" "$STACK_DIR/images.env"
  run_put bezig terugzetten "De start mislukte; de vorige versie wordt teruggezet."
  compose "${PROFILE[@]}" up -d --remove-orphans --wait --wait-timeout 240 || die "ook terugrollen mislukt"
  ensure_tunnel || true
  RUN_FAIL="Update mislukt. De vorige versie draait weer."
  die "update mislukt, vorige versie draait weer"
fi
RUN_FAIL="Update mislukt en er is geen vorige versie om naar terug te gaan."
die "update mislukt en er is geen vorige versie"
