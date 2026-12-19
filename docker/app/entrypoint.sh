#!/usr/bin/env bash
# Point d'entrée du conteneur de développement.
# Le service `app` (SAV_BOOTSTRAP=1) prépare le projet avant de lancer la
# commande : dépendances, fichier .env, clé et migrations. Le service `vite`
# démarre seulement quand `app` est sain, il n'a donc rien à préparer.
set -euo pipefail

stamp_changed() {
    # $1 = fichier de verrou, $2 = fichier témoin dans le dossier installé
    [ ! -f "$2" ] || ! cmp -s "$1" "$2"
}

if [ "${SAV_BOOTSTRAP:-0}" = "1" ]; then
    if [ ! -f .env ]; then
        echo "[sav] Création de .env depuis .env.example"
        cp .env.example .env
    fi

    # Temps réel (Q49) : complète un .env ancien avec les variables Reverb,
    # abandonne l'ancien défaut `log` et génère clé et secret (jamais affichés).
    while IFS= read -r line; do
        key="${line%%=*}"
        if ! grep -q "^${key}=" .env; then
            printf '%s\n' "$line" >> .env
        fi
    done < <(grep -E '^(REVERB|VITE_REVERB)_[A-Z_]+=' .env.example)
    sed -i 's/^BROADCAST_CONNECTION=log$/BROADCAST_CONNECTION=reverb/' .env
    for key in REVERB_APP_KEY REVERB_APP_SECRET; do
        if grep -qE "^${key}=$" .env; then
            sed -i "s/^${key}=$/${key}=$(php -r 'echo bin2hex(random_bytes(16));')/" .env
        fi
    done

    if [ ! -f vendor/autoload.php ] || stamp_changed composer.lock vendor/.composer.lock; then
        echo "[sav] Installation des dépendances PHP"
        composer install --no-interaction --prefer-dist --no-progress
        cp composer.lock vendor/.composer.lock
    fi

    if ! grep -qE '^APP_KEY=.+' .env; then
        echo "[sav] Génération de la clé d'application"
        php artisan key:generate --force
    fi

    if [ ! -d node_modules/.bin ] || stamp_changed package-lock.json node_modules/.package-lock.stamp; then
        echo "[sav] Installation des dépendances JavaScript"
        npm ci --no-audit --no-fund
        cp package-lock.json node_modules/.package-lock.stamp
    fi

    echo "[sav] Migrations"
    php artisan migrate --force
fi

exec "$@"
