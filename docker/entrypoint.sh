#!/bin/bash
# Runs from the Firefly base image before nginx starts.
# It migrates the existing database and refuses to invent a new APP_KEY.
set -euo pipefail

echo "Firefly III expense-sharing entrypoint"
echo "Image version: ${FIREFLY_III_VERSION:-unset}"
cd "${FIREFLY_III_PATH:-/var/www/html}"

if [ -z "${APP_KEY:-}" ] && [ -z "${APP_KEY_FILE:-}" ]; then
    echo "APP_KEY is empty. Refusing to generate one, because a new key cannot read existing encrypted data."
    exit 1
fi

if [ -n "${DB_HOST:-}" ]; then
    /usr/local/bin/wait-for-it.sh "${DB_HOST}:${DB_PORT:-3306}" -t 90
fi

php artisan package:discover --ansi
php artisan migrate --force --no-interaction
php artisan firefly-iii:upgrade-database --force --no-interaction

if [ ! -f storage/oauth-private.key ] || [ ! -f storage/oauth-public.key ]; then
    php artisan firefly-iii:laravel-passport-keys --no-interaction
fi
