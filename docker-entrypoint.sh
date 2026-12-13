#!/bin/sh
set -eu

php artisan config:clear --no-interaction

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    php artisan migrate --force --no-interaction
fi

php artisan optimize

exec "$@"
