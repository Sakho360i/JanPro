# Démo en ligne de JàngPro (données fictives, remises à zéro à chaque démarrage).
# Ne pas utiliser tel quel pour une vraie école : base SQLite éphémère.
# FrankenPHP sert l'application (le serveur intégré de PHP se bloque derrière le proxy de Render).
FROM dunglas/frankenphp:1-php8.3

# Render refuse les binaires dotés de « capabilities » : on recopie frankenphp sans elles.
RUN install-php-extensions zip intl pdo_sqlite gd \
 && cp /usr/local/bin/frankenphp /tmp/frankenphp \
 && mv /tmp/frankenphp /usr/local/bin/frankenphp

# Ne pas annoncer la version de PHP dans les réponses.
RUN echo "expose_php = Off" > "$PHP_INI_DIR/conf.d/securite.ini"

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
    SESSION_SECURE_COOKIE=true \
    LOG_CHANNEL=stderr \
    PORT=10000

EXPOSE 10000
CMD ["deploy/demo-start.sh"]
