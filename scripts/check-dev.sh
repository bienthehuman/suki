#!/usr/bin/env bash
# Checks a dev stack from outside: the API is healthy and a demo user can log in.
set -euo pipefail
base="http://localhost:${APP_PORT:-8280}"
jar="$(mktemp)"; trap 'rm -- "$jar"' EXIT
expect() { [ "$2" = "$3" ] || { echo "FAIL  $1: expected $3, got $2"; exit 1; }; echo "ok    $1"; }
code() { curl -sS -o /dev/null -w '%{http_code}' "$@"; }

expect "demo products" "$(docker compose exec -T app php artisan tinker --execute 'echo App\Models\Product::query()->count();' | tr -dc 0-9)" 320
expect "GET /up" "$(code "$base/up")" 200
expect "API reference" "$(code "$base/docs/api")" 200
o="Origin: http://localhost:5173"
expect "CSRF cookie" "$(code -c "$jar" -H "$o" "$base/sanctum/csrf-cookie")" 204
raw="$(awk '/XSRF-TOKEN/{print $7}' "$jar")"; xsrf="$(printf '%b' "${raw//%/\\x}")"
expect "demo login" "$(code -b "$jar" -H "$o" -H "Content-Type: application/json" -H "X-XSRF-TOKEN: $xsrf" \
  -d '{"email":"customer@suki.test","password":"password"}' "$base/api/v1/auth/login")" 200
