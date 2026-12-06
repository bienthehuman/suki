# Production image: FrankenPHP (Caddy + PHP 8.4) serving the API and the web client
# over HTTPS, from one origin (docker/prod/Caddyfile).

# The web client, built without the style guide. pnpm comes from packageManager.
FROM node:26-bookworm-slim AS web
ENV COREPACK_ENABLE_DOWNLOAD_PROMPT=0
RUN corepack enable
WORKDIR /web
COPY web/package.json web/pnpm-lock.yaml web/.npmrc ./
RUN pnpm install --frozen-lockfile
COPY web/ ./
RUN pnpm build

FROM dunglas/frankenphp:1-php8.4-bookworm

RUN install-php-extensions pdo_mysql redis intl zip pcntl bcmath opcache \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf "expose_php=Off\n; CSV imports take up to 5 MB (ImportProductsRequest).\nupload_max_filesize=6M\npost_max_size=8M\n" > "$PHP_INI_DIR/conf.d/zz-suki.ini"
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY api/composer.json api/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress
COPY api/ ./
COPY docker/prod/entrypoint.sh /usr/local/bin/suki-entrypoint
COPY docker/prod/Caddyfile /etc/frankenphp/Caddyfile
COPY --from=web /web/dist /app/web

# Runs as an ordinary user. The binary's file capability is dropped because
# compose removes every capability and Docker already allows low ports.
RUN chmod 755 /usr/local/bin/suki-entrypoint \
    && mkdir -p storage/app/private/imports storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && composer dump-autoload --no-dev --optimize --no-interaction \
    && rm /usr/bin/composer \
    && setcap -r /usr/local/bin/frankenphp \
    && useradd --system --uid 10001 --no-create-home suki \
    && chown -R suki storage bootstrap/cache /data /config
USER suki

ENTRYPOINT ["suki-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]
