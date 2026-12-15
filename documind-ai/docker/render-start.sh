#!/usr/bin/env bash

set -Eeuo pipefail

cd /var/www/html

echo "Starting DocuMind AI Cloud..."

if [ -z "${APP_KEY:-}" ]; then
    echo "ERROR: APP_KEY is missing."
    exit 1
fi

if [ "${APP_ENV:-}" != "production" ]; then
    echo "ERROR: APP_ENV must be production."
    exit 1
fi

echo "Preparing application..."

mkdir -p \
    storage/app/private \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache

su -s /bin/sh www-data -c "php artisan config:clear"

echo "Running database migrations..."

su -s /bin/sh www-data -c \
    "php artisan migrate --force --no-interaction"

echo "Caching application configuration..."

su -s /bin/sh www-data -c "php artisan config:cache"

echo "Starting Apache and Queue Worker..."

a2enconf documind-render

exec /usr/bin/supervisord \
    -c /var/www/html/docker/supervisord.conf
