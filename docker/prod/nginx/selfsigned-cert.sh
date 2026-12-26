#!/bin/sh
# Certificat auto-signé pour l'hôte de APP_URL, pour répéter la mise en ligne en
# local (docs/05 §7). Lancé à la main seulement ; n'écrase jamais un certificat.
set -eu

dir=/etc/nginx/certs

url="${APP_URL:?APP_URL est obligatoire}"

case "$url" in
    https://[!/]*) ;;
    *)
        echo "APP_URL doit être une adresse en https://." >&2
        exit 1
        ;;
esac

# Une clé restée seule n'est pas un certificat : la paire est alors refaite.
if [ -s "$dir/fullchain.pem" ]; then
    echo "Un certificat existe déjà dans $dir : rien n'est modifié."
    exit 0
fi

authority="${url#https://}"
authority="${authority%%/*}"

case "$authority" in
    '['*)
        host="${authority#?}"
        host="${host%%]*}"
        name="IP:$host"
        ;;
    *)
        host="${authority%%:*}"
        case "$host" in
            *[!0-9.]*) name="DNS:$host" ;;
            *) name="IP:$host" ;;
        esac
        ;;
esac

umask 077
openssl req -x509 -nodes -newkey rsa:2048 -days 365 \
    -keyout "$dir/privkey.pem" -out "$dir/fullchain.pem" \
    -subj "/CN=Lantiban SAV auto-signe" -addext "subjectAltName=$name"
chmod 644 "$dir/fullchain.pem"

echo "Certificat auto-signé créé pour $host."
