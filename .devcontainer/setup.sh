#!/usr/bin/env bash
# First start of the dev container: build the stack and seed the demo data.
set -euo pipefail
cd "$(dirname "$0")/.."
command -v make >/dev/null || { sudo apt-get update -qq && sudo apt-get install -y -qq make; }
[ -f api/.env ] || cp api/.env.example api/.env

if [ -n "${CODESPACE_NAME:-}" ]; then
  domain="${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN:-app.github.dev}"
  host="$CODESPACE_NAME-8280.$domain"
  web="$CODESPACE_NAME-8281.$domain"
  sed -i "s|^APP_URL=.*|APP_URL=https://$host|; s|^SANCTUM_STATEFUL_DOMAINS=.*|SANCTUM_STATEFUL_DOMAINS=$web,$host,localhost:8281,127.0.0.1:4173,localhost:8280|; s|^CORS_ALLOWED_ORIGINS=.*|CORS_ALLOWED_ORIGINS=https://$web|" api/.env
fi

make up
docker compose exec -T app php artisan db:seed --force
# The web app on port 8281, so a visitor can sign in as soon as setup finishes.
make web
