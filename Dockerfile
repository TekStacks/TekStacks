# syntax=docker/dockerfile:1
# TekStacks Community: one image for the app, queue, scheduler and Reverb, on FrankenPHP in classic mode (no
# worker, not Octane). It holds code only: settings, uploads and certificates live in the data root the compose file
# mounts. Build it with the compose file, or from the checkout's root: docker build -t tekstacks .
# The build context leaves out packages/ and the Satis login (.dockerignore), and composer.json loses every tekstacks/*
# package and repository but Packagist before anything installs, so no private package or Satis login reaches a layer.

FROM dunglas/frankenphp:1-php8.5-trixie AS base

# The extensions Preflight checks for, Redis, gd and exif for images, Imagick for record photos with libheif's HEVC
# decoder for HEIC photos, and the MariaDB client for tekstacks:backup and tekstacks:restore. Debian's current fixes
# are installed at build, so each release ships them.
RUN install-php-extensions bcmath exif gd imagick intl pcntl pdo_mysql redis zip \
    && apt-get update \
    && apt-get upgrade -y \
    && apt-get install -y --no-install-recommends libheif-plugin-libde265 mariadb-client \
    && rm -rf /var/lib/apt/lists/* \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf 'memory_limit=512M\nupload_max_filesize=100M\npost_max_size=110M\nexpose_php=Off\n' > "$PHP_INI_DIR/conf.d/tekstacks.ini"

WORKDIR /app

# Composer's packages, without the private ones.
FROM base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY . /app
RUN mkdir -p storage/app/public storage/app/private storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs \
    && removed=$(php docker/core-composer.php) \
    && composer update $removed --no-dev --no-interaction --no-progress --optimize-autoloader \
    && rm -rf /root/.composer /root/.cache

# The assets, built in Node. The CSS reads Filament's from vendor.
FROM node:24-trixie-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY --from=vendor /app /app
RUN npm run build

FROM base
COPY --from=vendor /app /app
COPY --from=assets /app/public/build /app/public/build
COPY docker/entrypoint.sh /usr/local/bin/tekstacks-entrypoint
COPY docker/artisan /usr/local/bin/artisan

# .env lives in the data root's config folder, storage is the data root's storage folder, and Caddy keeps its
# certificates in the data root's caddy folder. Archives from tekstacks:backup go to the backups folder. The containers
# run as PUID and PGID, chosen only when the stack starts, so bootstrap/cache is open to every user and sticky, like /tmp.
RUN rm -rf storage docker/core-composer.php /app/public/storage \
    && chmod 1777 bootstrap/cache \
    && mkdir storage \
    && ln -s /data/config/.env .env \
    && ln -s ../storage/app/public public/storage
ENV XDG_DATA_HOME=/data/caddy/data \
    XDG_CONFIG_HOME=/data/caddy/config \
    BACKUP_PATH=/data/backups \
    TEKSTACKS_WEB_RESTART=/tmp/tekstacks/restart-web

# FrankenPHP's own check asks Caddy's admin endpoint, which this image turns off; compose checks the app's /up.
HEALTHCHECK NONE
EXPOSE 8080 80 443 443/udp
ENTRYPOINT ["tekstacks-entrypoint"]
CMD ["app"]
