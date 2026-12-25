# =========================================================================
# Stage 1 — Installer les dépendances Composer (image légère)
# =========================================================================
# Même tag que docker/php/Dockerfile et la variable COMPOSER de ci.yml (#371).
FROM composer:2.11 AS composer-stage

WORKDIR /app

COPY composer.json composer.lock* ./

RUN composer install \
        --no-dev \
        --no-interaction \
        --no-autoloader \
        --no-scripts \
        --prefer-dist \
        --ignore-platform-reqs

COPY . .
RUN composer dump-autoload --optimize --no-scripts

# =========================================================================
# Stage 2 — Image de production : PHP-FPM 8.6 Alpine + Nginx + Supervisor
# =========================================================================
# Patch PHP épinglé : 8.6.1, version de sécurité (https://www.php.net/ChangeLog-8.php#8.6.1).
# Ne pas revenir à un tag flottant : le cache Buildx pourrait réutiliser une base vulnérable.
FROM php:8.6.1-fpm-alpine

# ---- Extensions absentes de l'image de base ----
# L'image officielle 8.6 ne compile plus mbstring (#431). oniguruma, sa
# bibliothèque, reste installée avec les dépendances d'exécution.
RUN apk add --no-cache --virtual .build-deps libzip-dev oniguruma-dev \
    && docker-php-ext-install zip mbstring \
    && apk del .build-deps

# ---- Dépendances runtime ----
RUN apk add --no-cache \
        nginx \
        supervisor \
        libzip \
        oniguruma \
        curl \
    && rm -f /etc/nginx/http.d/default.conf

# ---- Configuration PHP optimisée ----
COPY docker/php/php.ini /usr/local/etc/php/conf.d/custom.ini
RUN php -v \
    && php -r 'if (!extension_loaded("mbstring")) { fwrite(STDERR, "Extension PHP mbstring absente\n"); exit(1); } echo "mbstring=actif\n";'
RUN mkdir -p /var/log/php

# ---- Configuration Nginx & Supervisor ----
COPY docker/release/nginx.conf /etc/nginx/http.d/app.conf
COPY docker/release/supervisord.conf /etc/supervisor/conf.d/supervisord.conf

# ---- Code applicatif ----
WORKDIR /var/www/html

COPY --from=composer-stage /app /var/www/html

# ---- .env (valeurs de production sûres par défaut) ----
COPY docker/release/env.production .env

# ---- Version annoncée (pied de page, /api/v1/health) ----
# Le workflow de publication passe le tag de la release. Sans argument, la valeur
# par défaut de config/app.php s'applique. Une variable APP_VERSION fournie au
# démarrage du conteneur reste prioritaire sur le .env.
ARG APP_VERSION=""
RUN if [ -n "$APP_VERSION" ]; then \
        printf '%s\n' "$APP_VERSION" | grep -Eq '^v[0-9]+\.[0-9]+\.[0-9]+(-dev\.[1-9][0-9]*)?$' \
            || { echo "APP_VERSION invalide : $APP_VERSION" >&2; exit 1; }; \
        printf '\nAPP_VERSION=%s\n' "$APP_VERSION" >> .env; \
    fi

# ---- Répertoires Laravel & permissions ----
RUN mkdir -p bootstrap/cache \
        storage/framework/sessions \
        storage/framework/views \
        storage/framework/cache/data \
        storage/logs \
        storage/app/public \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

# ---- Entrypoint ----
COPY docker/release/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

EXPOSE 80

# Health check via l'endpoint /up de Laravel (retourne 200 quand l'app est prête)
HEALTHCHECK --interval=30s --timeout=10s --start-period=30s --retries=3 \
    CMD curl -sf http://localhost/up || exit 1

ENTRYPOINT ["/entrypoint.sh"]
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]
