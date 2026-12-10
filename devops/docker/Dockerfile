# syntax=docker/dockerfile:1.7

# Build context is the repository root:
#   docker build -f devops/docker/Dockerfile --target php_prod .
# Application code is in project/, image configuration in devops/docker/.

ARG PHP_VERSION=8.5
ARG CADDY_VERSION=2.10

########################################
# Base PHP-FPM image (shared by dev and prod)
########################################
FROM php:${PHP_VERSION}-fpm-trixie AS php_base

WORKDIR /app

COPY --from=ghcr.io/mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends acl file unzip libfcgi-bin; \
    rm -rf /var/lib/apt/lists/*; \
    install-php-extensions \
        apcu \
        exif \
        imagick \
        intl \
        opcache \
        pcntl \
        pdo_pgsql \
        zip \
    ;

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    MEDIA_STORAGE_DIR=/var/storage/media

COPY devops/docker/php/conf.d/10-app.ini $PHP_INI_DIR/conf.d/
COPY devops/docker/php/php-fpm.d/zz-app.conf /usr/local/etc/php-fpm.d/zz-app.conf
COPY --chmod=755 devops/docker/php/docker-entrypoint.sh /usr/local/bin/docker-entrypoint
COPY --chmod=755 devops/docker/php/healthcheck.sh /usr/local/bin/php-fpm-healthcheck

ENTRYPOINT ["docker-entrypoint"]
CMD ["php-fpm"]

########################################
# Dev
########################################
FROM php_base AS php_dev

ENV APP_ENV=dev
RUN mv "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"
COPY devops/docker/php/conf.d/20-dev.ini $PHP_INI_DIR/conf.d/

########################################
# Prod: dependencies and code
########################################
FROM php_base AS php_prod

ENV APP_ENV=prod
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY devops/docker/php/conf.d/20-prod.ini $PHP_INI_DIR/conf.d/

COPY project/composer.json project/composer.lock project/symfony.lock ./
# Own packages are path repositories — needed already at the composer install step.
COPY project/packages ./packages
RUN composer install --no-dev --no-scripts --no-autoloader --no-progress --prefer-dist

COPY project/ ./
RUN set -eux; \
    mkdir -p var/cache var/log; \
    composer dump-autoload --classmap-authoritative --no-dev; \
    composer dump-env prod; \
    composer run-script --no-dev post-install-cmd; \
    php bin/console asset-map:compile; \
    chown -R www-data:www-data var; \
    rm -f .env.local.php.dist

########################################
# Caddy with modules for running behind Cloudflare:
#   caddy-dns/cloudflare      — Let's Encrypt certificate via DNS-01 (no inbound port 80 needed, auto-renewal)
#   caddy-cloudflare-ip       — trusted_proxies with the current Cloudflare networks (real client IP in logs)
########################################
FROM caddy:${CADDY_VERSION}-builder-alpine AS caddy_builder

RUN xcaddy build \
    --with github.com/caddy-dns/cloudflare \
    --with github.com/WeidiDeng/caddy-cloudflare-ip

########################################
# Prod: Caddy with the application's static files
########################################
FROM caddy:${CADDY_VERSION}-alpine AS caddy_prod

COPY --from=caddy_builder /usr/bin/caddy /usr/bin/caddy
COPY devops/docker/caddy/Caddyfile /etc/caddy/Caddyfile
COPY --from=php_prod /app/public /app/public
