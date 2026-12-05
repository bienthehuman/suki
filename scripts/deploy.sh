#!/usr/bin/env bash
# Build, migrate, start and check the production stack (DEPLOY.md). Never deletes data.
set -euo pipefail
cd "$(dirname "$0")/.."
env_file="${ENV_FILE:-.env.production}"
[ -f "$env_file" ] || { echo "Missing $env_file. See DEPLOY.md." >&2; exit 1; }
compose=(docker compose -f compose.prod.yaml --env-file "$env_file")

"${compose[@]}" build app
"${compose[@]}" up -d --wait mysql redis
"${compose[@]}" run --rm -T migrate
"${compose[@]}" up -d --wait --remove-orphans app scheduler worker
echo "Deployed. The app is healthy."
