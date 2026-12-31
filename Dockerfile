FROM dunglas/frankenphp:1.14.2-php8.4.29-alpine AS php-base

# Set working directory
WORKDIR /app

# Install system dependencies & PHP extensions required by Laravel & PostgreSQL.
# sqlite pdo_sqlite is kept for local/dev parity; pdo_pgsql/pgsql for production.
RUN install-php-extensions \
    pdo_sqlite \
    pdo_mysql \
    pdo_pgsql \
    pgsql \
    pcntl \
    redis \
    gd \
    intl \
    zip \
    bcmath

# Keep the PDF renderer, fonts and database backup client in production.
RUN apk add --no-cache tini chromium postgresql-client ttf-liberation font-carlito font-noto-arabic

# Install Times New Roman Bold for the report folder labels.
RUN apk add --no-cache msttcorefonts-installer && update-ms-fonts && \
    mkdir -p /usr/local/share/fonts && \
    cp "$(find /usr/share/fonts -iname 'timesbd.ttf' -o -iname 'Times_New_Roman_Bold.ttf' | head -n 1)" /usr/local/share/fonts/timesbd.ttf

FROM composer:2 AS composer-bin

# Dependencies change less often than application code. Keep Composer and
# Git out of the final image. Run Laravel hooks only once the source exists.
FROM php-base AS vendor
RUN apk add --no-cache git
COPY --from=composer-bin /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-progress --no-scripts --no-autoloader --no-cache

FROM php-base AS application
# A change to one controller should not require pulling the full vendor tree again.
COPY --from=vendor /app/vendor/ ./vendor/
COPY . .
RUN --mount=type=bind,from=composer-bin,source=/usr/bin/composer,target=/usr/local/bin/composer \
    mkdir -p bootstrap/cache storage/app/public storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs && \
    composer dump-autoload --no-dev --optimize --no-interaction

# Tailwind scans PHP, Blade and Filament sources, including vendor/.
FROM node:24-alpine AS frontend
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund
COPY --from=application /app/ ./
RUN npm run build

FROM node:24-alpine AS rpp-dependencies
WORKDIR /rpp
COPY resources/rpp/package*.json ./
RUN npm ci --omit=dev --ignore-scripts --no-audit --no-fund

FROM application AS production
RUN apk add --no-cache nodejs
COPY --from=rpp-dependencies /rpp/node_modules/ ./resources/rpp/node_modules/
COPY docker/php-security.ini /usr/local/etc/php/conf.d/99-security.ini
COPY --from=frontend /app/public/build/ ./public/build/
# Set appropriate permissions for directories the runtime must write to.
# Run as non-root where possible; storage & bootstrap/cache stay group-writable.
RUN chmod -R 775 /app/storage /app/bootstrap/cache && \
    chmod +x /app/docker-entrypoint.sh

# Expose port (Coolify maps this). PORT env can override at runtime.
EXPOSE 8000

# Octane server is configured in config/octane.php (default: frankenphp).
ENV OCTANE_SERVER=frankenphp

# Keep the release identity with this image even when the registry tag moves.
ARG RELEASE_SHA
ARG RELEASE_VERSION
RUN if [ -n "$RELEASE_SHA" ]; then \
    printf '{"commit":"%s","version":"%s","built_at":"%s"}\n' \
        "$RELEASE_SHA" "$RELEASE_VERSION" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" > /app/release.json; \
    fi

# Runtime entrypoint builds caches against the real (injected) env, optionally runs
# migrations, then starts Octane/FrankenPHP.
CMD ["/sbin/tini", "--", "/app/docker-entrypoint.sh"]
