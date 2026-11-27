# Development image for Lenny's one application container.
#
# FrankenPHP (Caddy + PHP 8.4). The app directory is bind-mounted at /app; vendor/ is not
# baked in. The production image (no dev tooling, code baked in) is added with the first
# release.
FROM dunglas/frankenphp:1.13.2-php8.4.27-bookworm

ARG UID=1000
ARG GID=1000

# git/unzip: composer. libicu: intl. SQLite is part of the PHP image (pdo_sqlite).
RUN apt-get update && apt-get install -y --no-install-recommends git unzip libicu-dev \
    && rm -rf /var/lib/apt/lists/*

RUN install-php-extensions intl opcache apcu

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php/conf.d/dev.ini /usr/local/etc/php/conf.d/zz-dev.ini
COPY docker/php/Caddyfile /etc/caddy/Caddyfile

# Run as a user matching the host UID so bind-mounted files stay writable. If the UID
# already exists in the image (0 when the host user is root), reuse that account.
RUN set -eux; \
    if ! getent passwd "${UID}" >/dev/null; then \
        getent group "${GID}" >/dev/null || groupadd -g "${GID}" app; \
        useradd -m -u "${UID}" -g "${GID}" -s /bin/bash app; \
    fi; \
    setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp; \
    chown -R "${UID}:${GID}" /data/caddy /config/caddy

WORKDIR /app
ENV APP_ENV=dev \
    COMPOSER_MEMORY_LIMIT=-1 \
    SERVER_NAME=":80"

EXPOSE 80
