#!/usr/bin/env bash
# Prints a .env.production with fresh random secrets. Usage: generate-secrets.sh <domain>
set -euo pipefail
domain="${1:?usage: generate-secrets.sh <domain>}"
cat <<ENV
DOMAIN=$domain
APP_KEY=base64:$(openssl rand -base64 32)
DB_ROOT_PASSWORD=$(openssl rand -hex 24)
DB_OWNER_PASSWORD=$(openssl rand -hex 24)
DB_APP_PASSWORD=$(openssl rand -hex 24)
ENV
