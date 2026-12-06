# syntax=docker/dockerfile:1
# Laravel API image: PHP-FPM for `app`, and the same image runs `queue`, `scheduler` and `migrate`.
# Build from the repo root: docker build -f ops/docker/app/Dockerfile .
# Base images pinned by digest (refresh via Dependabot or by hand in a PR).

FROM php:8.6-fpm-alpine@sha256:31d659619113bbf45ca69dfb04c7220f095c2b814d58ea373204aaa237eeb2a1 AS base
# OPcache is built into PHP 8.5; only the other extensions are compiled here.
# apk upgrade: pick up Alpine security fixes released after the base image digest (Trivy gate in CI).
RUN set -eux; \
    apk upgrade --no-cache; \
    apk add --no-cache icu-libs libpq; \
    apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev postgresql-dev linux-headers; \
    docker-php-ext-install -j"$(nproc)" intl pcntl pdo_pgsql; \
    apk del .build-deps; \
    rm -rf /tmp/* /usr/src/php*
WORKDIR /var/www/html

FROM base AS vendor
COPY --from=composer:2@sha256:5b2137f112f939a92788ceb5e55f54859d9dbf467a44037cf7760bdda949f365 /usr/bin/composer /usr/bin/composer
ARG COMPOSER_PREFER=--prefer-dist
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress ${COMPOSER_PREFER} --no-scripts --no-autoloader
COPY backend/ ./
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative \
    && rm -f bootstrap/cache/*.php

FROM base AS runtime
ARG APP_VERSION=0.0.0
ENV APP_ENV=production \
    APP_DEBUG=false \
    APP_VERSION=${APP_VERSION} \
    LOG_CHANNEL=stderr
COPY ops/docker/app/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY ops/docker/app/fpm.conf /usr/local/etc/php-fpm.d/zz-app.conf
COPY ops/docker/app/entrypoint.sh /usr/local/bin/app-entrypoint
COPY --from=vendor --chown=root:root /var/www/html /var/www/html
# Code is read-only for the runtime user; only storage/ and bootstrap/cache/ are writable.
RUN chmod 0755 /usr/local/bin/app-entrypoint \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data
EXPOSE 9000
ENTRYPOINT ["app-entrypoint"]
CMD ["app"]
