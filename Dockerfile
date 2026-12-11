# Démo en ligne de JàngPro (données fictives, remises à zéro à chaque démarrage).
# Ne pas utiliser tel quel pour une vraie école : base SQLite éphémère, serveur PHP intégré.
FROM php:8.3-cli

RUN apt-get update \
 && apt-get install -y --no-install-recommends git unzip libzip-dev libicu-dev \
 && docker-php-ext-install zip intl \
 && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY composer.json composer.lock ./
# Faker (dépendance de dev) sert au jeu de données de démonstration.
RUN composer install --no-interaction --no-scripts --no-autoloader --prefer-dist

COPY . .
RUN composer dump-autoload --optimize \
 && chmod +x deploy/demo-start.sh

ENV APP_ENV=demo \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    PHP_CLI_SERVER_WORKERS=4 \
    PORT=10000

EXPOSE 10000
CMD ["deploy/demo-start.sh"]
