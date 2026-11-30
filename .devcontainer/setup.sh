#!/usr/bin/env bash
# First start of the dev container: build the stack and seed the demo data.
set -euo pipefail
cd "$(dirname "$0")/.."
command -v make >/dev/null || { sudo apt-get update -qq && sudo apt-get install -y -qq make; }
[ -f api/.env ] || cp api/.env.example api/.env

if [ -n "${CODESPACE_NAME:-}" ]; then
  host="$CODESPACE_NAME-8280.${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN:-app.github.dev}"
  sed -i "s|^APP_URL=.*|APP_URL=https://$host|; s|^SANCTUM_STATEFUL_DOMAINS=.*|SANCTUM_STATEFUL_DOMAINS=$host,localhost:5173,localhost:8280|" api/.env
fi

make up
docker compose exec -T app php artisan db:seed --force
