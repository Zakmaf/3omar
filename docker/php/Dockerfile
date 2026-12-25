# =========================================================================
# Stage 1 — Installer les dépendances Composer (image légère)
# =========================================================================
# Même tag que docker/release/Dockerfile et la variable COMPOSER de ci.yml (#371).
FROM composer:2.11 AS composer-stage

WORKDIR /app

# Copier uniquement les fichiers nécessaires à composer install
COPY composer.json composer.lock* ./

# Installer les dépendances (--no-dev pour la prod, --ignore-platform-reqs
# évite les erreurs liées aux extensions PHP manquantes dans l'image composer)
RUN composer install \
        --no-dev \
        --no-interaction \
        --no-autoloader \
        --no-scripts \
        --prefer-dist \
        --ignore-platform-reqs

# Copier le reste du code et optimiser l'autoloader
COPY . .
RUN composer dump-autoload --optimize --no-scripts

# =========================================================================
# Stage 2 — Image PHP-FPM 8.6 Alpine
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
        libzip \
        oniguruma \
        curl

# ---- Configuration PHP optimisée ----
COPY docker/php/php.ini /usr/local/etc/php/conf.d/custom.ini
RUN php -v \
    && php -r 'if (!extension_loaded("mbstring")) { fwrite(STDERR, "Extension PHP mbstring absente\n"); exit(1); } echo "mbstring=actif\n";'

# ---- Code applicatif ----
WORKDIR /var/www/html

# Copier les dépendances installées par Composer depuis le stage 1
COPY --from=composer-stage /app /var/www/html

# ---- .env ----
# Fournit une configuration locale par défaut ; générer APP_KEY au déploiement.
RUN cp .env.example .env

# ---- Créer les répertoires Laravel (non inclus dans Composer) ----
RUN mkdir -p bootstrap/cache \
        storage/framework/sessions \
        storage/framework/views \
        storage/framework/cache/data \
        storage/logs \
        storage/app/public

# ---- Permissions ----
RUN chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

# ---- Entrypoint ----
COPY docker/php/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

EXPOSE 9000

ENTRYPOINT ["/entrypoint.sh"]
CMD ["php-fpm"]
