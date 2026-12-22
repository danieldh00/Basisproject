#!/bin/sh
# Entrypoint of the API image. First argument picks the role:
#   app        PHP-FPM (default)
#   queue      queue worker
#   scheduler  Laravel scheduler
#   migrate    run migrations once and exit (uses the migration role, see ops/docker/db/)
#   <other>    executed as-is (e.g. `php artisan about`)
# Secrets can be passed as files: <NAME>_FILE=/run/secrets/... sets <NAME> from that file.
set -eu

for var in APP_KEY DB_PASSWORD MAIL_PASSWORD GRAPH_CLIENT_SECRET GITHUB_TOKEN PASSPORT_PRIVATE_KEY; do
  file_var="${var}_FILE"
  eval "file=\${$file_var:-}"
  if [ -n "$file" ]; then
    [ -r "$file" ] || { echo "entrypoint: $file_var=$file is not readable" >&2; exit 1; }
    export "$var=$(cat "$file")"
  fi
done

if [ "${1:-app}" = migrate ] && [ -n "${DB_MIGRATE_USERNAME:-}" ]; then
  export DB_USERNAME="$DB_MIGRATE_USERNAME"
  if [ -n "${DB_MIGRATE_PASSWORD_FILE:-}" ]; then
    [ -r "$DB_MIGRATE_PASSWORD_FILE" ] || { echo "entrypoint: DB_MIGRATE_PASSWORD_FILE=$DB_MIGRATE_PASSWORD_FILE is not readable" >&2; exit 1; }
    DB_PASSWORD="$(cat "$DB_MIGRATE_PASSWORD_FILE")"
    export DB_PASSWORD
  fi
fi

# MCP connector (ADR 0019): the app container signs the OAuth tokens. Without a key passed in (PASSPORT_PRIVATE_KEY or
# _FILE) it generates one RSA key on first start and keeps it in the storage volume, so no host step is needed.
# Written atomically with mode 0600; an existing key is never replaced. Losing it only means reconnecting Claude.
if [ "${1:-app}" = app ] && [ -z "${PASSPORT_PRIVATE_KEY:-}" ]; then
  key_file="${OAUTH_KEY_PATH:-/var/www/html/storage/oauth/private.key}"
  if [ ! -s "$key_file" ]; then
    (
      umask 077
      mkdir -p "$(dirname "$key_file")"
      tmp="$key_file.tmp.$$"
      php -r '$key = openssl_pkey_new(["private_key_bits" => 4096, "private_key_type" => OPENSSL_KEYTYPE_RSA]);
        if ($key === false || ! openssl_pkey_export($key, $pem)) { fwrite(STDERR, "openssl failed\n"); exit(1); }
        echo $pem;' >"$tmp" && mv "$tmp" "$key_file" || { rm -f "$tmp"; exit 1; }
    ) || { echo "entrypoint: could not generate the OAuth key in $key_file" >&2; exit 1; }
    echo "entrypoint: OAuth key generated in $key_file" >&2
  fi
  grep -q 'BEGIN PRIVATE KEY' "$key_file" || { echo "entrypoint: $key_file is not a private key" >&2; exit 1; }
  PASSPORT_PRIVATE_KEY="$(cat "$key_file")"
  export PASSPORT_PRIVATE_KEY
fi

# Caches are built at start because they depend on the runtime environment.
php artisan config:cache --quiet
php artisan route:cache --quiet
php artisan event:cache --quiet

case "${1:-app}" in
  app) exec php-fpm --nodaemonize ;;
  queue) exec php artisan queue:work --sleep=3 --tries=3 --max-time=3600 --memory=192 ;;
  # Fetch the Access keys right away, so the origin check does not wait for the first scheduled minute.
  # Next to it the listener of the house page (ADR 0077): it stops every hour and after an error, the loop starts it again.
  scheduler)
    php artisan access:refresh-certs || true
    (while :; do php artisan house:listen || true; sleep 5; done) &
    exec php artisan schedule:work
    ;;
  migrate) exec php artisan migrate --force --no-interaction ;;
  *) exec "$@" ;;
esac
