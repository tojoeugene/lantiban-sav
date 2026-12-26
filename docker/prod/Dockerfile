# Images de production (docs/05 §7) :
#   - cible `app` : PHP-FPM, workers, scheduler et Reverb ;
#   - cible `nginx` : entrée HTTPS et fichiers statiques.
# Le contexte est filtré par .dockerignore. Seuls APP_URL et la clé publique
# Reverb sont des arguments de construction : `docker history` les montre,
# aucun secret ne passe par RUN, ARG ou ENV (INV-4).
FROM node:22-bookworm-slim AS node
FROM composer:2 AS composer
# Binaire statique : celui de Debian est trop ancien (Q81).
FROM restic/restic:0.20.0 AS restic

# PHP 8.3, comme la CI et l'image de développement.
FROM php:8.3-fpm-bookworm AS base

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql redis intl bcmath zip pcntl opcache

WORKDIR /var/www/html

# Construction : dépendances de production et assets Vite. Le plugin Vite de
# Wayfinder appelle `php artisan`, PHP et Node doivent donc vivre ensemble.
FROM base AS build

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm

ENV COMPOSER_ALLOW_SUPERUSER=1

# Sans les scripts : `package:discover` et `wayfinder:generate` demandent le code.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-progress --no-scripts --no-autoloader

COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund

COPY . .
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && composer dump-autoload --no-dev --optimize --no-interaction

# Adresse temps réel vue par le navigateur, inscrite dans les assets : l'hôte et
# le port de APP_URL, en WSS. La changer impose de reconstruire les images.
ARG APP_URL
ARG REVERB_APP_KEY
RUN set -eu; \
    export VITE_REVERB_SCHEME=https VITE_REVERB_APP_KEY="${REVERB_APP_KEY:-}"; \
    VITE_REVERB_HOST="$(php -r 'echo parse_url((string) getenv("APP_URL"), PHP_URL_HOST);')"; \
    VITE_REVERB_PORT="$(php -r 'echo parse_url((string) getenv("APP_URL"), PHP_URL_PORT) ?: 443;')"; \
    export VITE_REVERB_HOST VITE_REVERB_PORT; \
    if [ -z "$VITE_REVERB_HOST" ] || [ -z "$VITE_REVERB_APP_KEY" ]; then \
        echo "Arguments APP_URL (avec un hôte) et REVERB_APP_KEY obligatoires." >&2; exit 1; \
    fi; \
    npm run build

# Code lisible par l'utilisateur sans privilège, quel que soit le umask du poste
# ou du serveur qui a extrait le dépôt.
RUN chmod -R a+rX app artisan bootstrap composer.json config database lang public resources routes vendor

FROM base AS app

# Sauvegarde et restauration (docs/05 §11) : `restic`, les clients PostgreSQL de
# la version du serveur (dépôt PGDG), `ssh` pour un stockage SFTP et les fuseaux
# horaires, qui donnent les jours de la rétention.
COPY --from=restic --chown=root:root /usr/bin/restic /usr/bin/restic
RUN set -eu; \
    install -d /usr/share/postgresql-common/pgdg; \
    curl -fsSL -o /usr/share/postgresql-common/pgdg/apt.postgresql.org.asc \
        https://www.postgresql.org/media/keys/ACCC4CF8.asc; \
    echo "deb [signed-by=/usr/share/postgresql-common/pgdg/apt.postgresql.org.asc] https://apt.postgresql.org/pub/repos/apt bookworm-pgdg main" \
        > /etc/apt/sources.list.d/pgdg.list; \
    apt-get update; \
    apt-get install -y --no-install-recommends postgresql-client-18 openssh-client tzdata; \
    rm -rf /var/lib/apt/lists/*
COPY --chmod=644 docker/prod/ssh.conf /etc/ssh/ssh_config.d/sav.conf

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY --chmod=644 docker/prod/php.ini /usr/local/etc/php/conf.d/zz-sav.ini
COPY --chmod=644 docker/prod/php-fpm.conf /usr/local/etc/php-fpm.d/zz-sav.conf
COPY --chmod=755 docker/prod/entrypoint.sh /usr/local/bin/sav-entrypoint

# Fichiers d'exécution seulement : ni sources du frontend, ni node_modules.
COPY --from=build /var/www/html/artisan /var/www/html/composer.json ./
COPY --from=build /var/www/html/app ./app
COPY --from=build /var/www/html/bootstrap ./bootstrap
COPY --from=build /var/www/html/config ./config
COPY --from=build /var/www/html/database ./database
COPY --from=build /var/www/html/lang ./lang
COPY --from=build /var/www/html/public ./public
COPY --from=build /var/www/html/resources/views ./resources/views
COPY --from=build /var/www/html/routes ./routes
COPY --from=build /var/www/html/vendor ./vendor

# Le code appartient à root ; l'utilisateur sans privilège n'écrit que dans
# `storage` et `bootstrap/cache`. Le volume des pièces jointes reprend le
# propriétaire du dossier créé ici.
RUN mkdir -p storage/app/attachments storage/app/private storage/app/public storage/app/backup /backup \
        storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && chown root:root /var/www /var/www/html \
    && chmod 755 /var/www /var/www/html \
    && chmod 700 storage/app/backup \
    && chown -R www-data:www-data storage bootstrap/cache /backup

# `tinker` écrit sa configuration hors du code.
ENV XDG_CONFIG_HOME=/tmp/.config

USER www-data

ENTRYPOINT ["sav-entrypoint"]
CMD ["php-fpm"]

FROM nginx:1-alpine AS nginx

# `openssl` sert au certificat auto-signé des répétitions.
RUN apk add --no-cache openssl \
    && rm /etc/nginx/conf.d/default.conf \
    && mkdir -p /etc/nginx/certs

# Le modèle ne remplace que les variables SAV_*, pas celles de Nginx.
ENV NGINX_ENVSUBST_FILTER=^SAV_

COPY --chmod=644 docker/prod/nginx/sav.conf.template /etc/nginx/templates/sav.conf.template
COPY --chmod=755 docker/prod/nginx/15-sav-url.envsh /docker-entrypoint.d/15-sav-url.envsh
COPY --chmod=755 docker/prod/nginx/selfsigned-cert.sh /usr/local/bin/sav-selfsigned-cert

COPY --from=build /var/www/html/public /var/www/html/public
