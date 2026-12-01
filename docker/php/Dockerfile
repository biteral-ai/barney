# Development image for Barney's one application container.
#
# FrankenPHP (Caddy + PHP 8.4). The app directory is bind-mounted at /app; vendor/ is not
# baked in. The production image (no dev tooling, code baked in) is added with the first
# release.
FROM dunglas/frankenphp:1.13.2-php8.4.27-bookworm

ARG UID=1000
ARG GID=1000

# git/unzip: composer. libicu: intl. SQLite is part of the PHP image (pdo_sqlite).
# openssh-client and Docker's command-line client: Barney drives Docker on its work hosts over SSH
# (Hosts context). Only the client: the app never runs Docker itself. With its buildx plugin:
# without it `docker build` falls back to the legacy builder, which has no `--progress` and is
# being removed, so a project's image could not be built.
RUN apt-get update && apt-get install -y --no-install-recommends git unzip libicu-dev openssh-client ca-certificates curl \
    && install -m 0755 -d /etc/apt/keyrings \
    && curl -fsSL https://download.docker.com/linux/debian/gpg -o /etc/apt/keyrings/docker.asc \
    && echo "deb [arch=amd64 signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/debian bookworm stable" > /etc/apt/sources.list.d/docker.list \
    && apt-get update && apt-get install -y --no-install-recommends docker-ce-cli docker-buildx-plugin \
    && rm -rf /var/lib/apt/lists/*

# The SSH settings of each work host are written by Barney under its data folder
# (App\Hosts\Infrastructure\Ssh); the system's SSH client reads them from there.
RUN printf 'Include /app/var/ssh/hosts/*.conf\n' > /etc/ssh/ssh_config.d/barney.conf

# pcntl: the worker stops cleanly on a stop signal, after the step it is doing. gd: uploaded
# images (project logos, profile images) are decoded and written again, which strips what they carry.
RUN install-php-extensions intl opcache apcu pcntl gd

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
