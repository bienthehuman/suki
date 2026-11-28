#!/bin/sh
# Config is cached at start, not at build: it depends on this container's environment.
set -eu
php artisan config:cache --quiet
php artisan route:cache --quiet
exec "$@"
