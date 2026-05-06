#!/bin/sh
set -e

cd /var/www/html

if [ ! -f .env ] && [ -f .env.example ]; then
    cp .env.example .env
fi

mkdir -p storage/logs \
    storage/framework/cache \
    storage/framework/views \
    storage/framework/sessions \
    bootstrap/cache \
    public/css \
    public/js

chown -R www-data:www-data storage bootstrap/cache || true
chmod -R ug+rwX storage bootstrap/cache || true
chmod -R 0777 storage bootstrap/cache || true

if [ -f composer.json ] && [ ! -d vendor ]; then
    composer install --no-interaction --prefer-dist
fi

# Legacy frontend assets are stored in project-level css/js folders.
# Mirror them into public/ so Apache can serve /css/* and /js/*.
if [ -d css ]; then
    cp -f css/* public/css/ 2>/dev/null || true
fi

if [ -d js ]; then
    cp -f js/* public/js/ 2>/dev/null || true
fi

if [ -f .env ] && [ -f artisan ]; then
    if ! grep -q '^APP_KEY=' .env || grep -q '^APP_KEY=$' .env; then
        php artisan key:generate --force || true
    fi
fi

exec "$@"
