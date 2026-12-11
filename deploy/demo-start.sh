#!/bin/sh
# Démarrage de la démo : base SQLite neuve, données fictives, serveur sur $PORT.
set -e
cd /app
[ -f .env ] || cp .env.example .env
if [ -z "$APP_KEY" ]; then APP_KEY="$(php artisan key:generate --show)"; export APP_KEY; fi
rm -f database/database.sqlite && touch database/database.sqlite
php artisan migrate --seed --force
exec php artisan serve --host=0.0.0.0 --port="${PORT:-10000}"
