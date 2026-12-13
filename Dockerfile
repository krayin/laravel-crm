# Coolify build for Krayin CRM (Audixav fork of krayin/laravel-crm).
# Coolify's automatic Railpack builder does not install the calendar, gd and zip
# PHP extensions that composer needs, so the build uses this Dockerfile instead.
FROM dunglas/frankenphp:php8.3-trixie

RUN install-php-extensions calendar gd zip intl bcmath pdo_mysql pcntl exif

RUN apt-get update \
 && apt-get install -y --no-install-recommends git unzip nodejs npm \
 && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    APP_ENV=production \
    SERVER_NAME=:80

WORKDIR /app

COPY . .

RUN composer install --no-dev --optimize-autoloader --no-interaction --no-scripts \
 && npm install \
 && npm run build \
 && rm -rf node_modules \
 && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chmod -R 775 storage bootstrap/cache

# The default FrankenPHP image serves /app/public on port 80.
EXPOSE 80
