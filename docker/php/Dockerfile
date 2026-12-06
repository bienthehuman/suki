# Development image for the API. Production image arrives in slice 0.6.
FROM php:8.4-cli-bookworm

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql pdo_pgsql pdo_sqlsrv redis intl zip pcntl bcmath opcache pcov \
    && apt-get update && apt-get install -y --no-install-recommends git unzip default-mysql-client \
    && rm -rf /var/lib/apt/lists/*

RUN printf "expose_php=Off\n; CSV imports take up to 5 MB (ImportProductsRequest).\nupload_max_filesize=6M\npost_max_size=8M\n" > "$PHP_INI_DIR/conf.d/zz-suki.ini"

# Coverage for `make coverage`, off unless asked for (-d pcov.enabled=1), so other runs pay nothing.
RUN printf "pcov.enabled=0\npcov.directory=/var/www/api/app\n" > "$PHP_INI_DIR/conf.d/zz-pcov.ini"

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Match the host user so files written in the bind mount stay editable.
ARG UID=1000
ARG GID=1000
RUN groupadd -g ${GID} dev && useradd -m -u ${UID} -g ${GID} dev
USER dev

WORKDIR /var/www/api
