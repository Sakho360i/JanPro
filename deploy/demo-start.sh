#!/bin/sh
# Démarrage de la démo : base SQLite neuve, données fictives, serveur sur $PORT.
set -e
cd /app
[ -f .env ] || cp .env.example .env
if [ -z "$APP_KEY" ]; then APP_KEY="$(php artisan key:generate --show)"; export APP_KEY; fi
rm -f database/database.sqlite && touch database/database.sqlite
php artisan migrate --seed --force
exec frankenphp php-server --listen ":${PORT:-10000}" --root public/
