# Image de développement unique pour les services `app` et `vite` :
# le plugin Vite de Wayfinder appelle `php artisan`, PHP et Node doivent
# donc vivre dans le même conteneur. PHP 8.3, comme la CI.
FROM node:22-bookworm-slim AS node
FROM composer:2 AS composer

FROM php:8.3-cli-bookworm

ARG UID=1000
ARG GID=1000

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip curl ca-certificates \
    && install-php-extensions pdo_pgsql redis intl bcmath zip pcntl \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

RUN groupadd --gid "${GID}" app \
    && useradd --uid "${UID}" --gid "${GID}" --create-home --shell /bin/bash app \
    && mkdir -p /var/www/html/vendor /var/www/html/node_modules /var/www/html/storage/app/attachments \
    && chown -R app:app /var/www/html

COPY docker/app/php.ini /usr/local/etc/php/conf.d/zz-sav.ini
COPY docker/app/entrypoint.sh /usr/local/bin/sav-entrypoint
RUN chmod +x /usr/local/bin/sav-entrypoint

ENV COMPOSER_HOME=/home/app/.composer \
    npm_config_cache=/home/app/.npm

USER app
WORKDIR /var/www/html
RUN git config --global --add safe.directory /var/www/html

ENTRYPOINT ["sav-entrypoint"]
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
