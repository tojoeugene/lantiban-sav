#!/bin/sh
# Point d'entrée des conteneurs PHP de production : refuse de démarrer sur une
# configuration vide ou dangereuse (docs/05 §9), puis met en cache la
# configuration, les routes, les vues et les événements. La sortie standard
# reste celle de la commande lancée.
set -eu

# Un cache d'un démarrage précédent ferait juger d'anciens réglages.
rm -f bootstrap/cache/config.php

php artisan sav:check-config >&2
php artisan optimize >&2

exec "$@"
