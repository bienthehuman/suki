#!/usr/bin/env bash
# Boots the production stack from nothing, in its own compose project with
# throwaway secrets, and checks it from outside and inside. Used by the
# `production` CI job; safe to run next to a dev stack. Removes only what it made.
set -euo pipefail
cd "$(dirname "$0")/.."
export COMPOSE_PROJECT_NAME="suki-smoke-$$" ENV_FILE
ENV_FILE="$(mktemp)"
scripts/generate-secrets.sh localhost > "$ENV_FILE"
export HTTP_PORT="${HTTP_PORT:-28080}" HTTPS_PORT="${HTTPS_PORT:-28443}"
c=(docker compose -f compose.prod.yaml --env-file "$ENV_FILE")
cleanup() { code=$?; [ $code -eq 0 ] || "${c[@]}" logs --tail 60 app worker mysql || true; "${c[@]}" --profile tools down -v >/dev/null 2>&1 || true; rm -- "$ENV_FILE"; exit $code; }
trap cleanup EXIT
fail() { echo "FAIL  $1"; exit 1; }

scripts/deploy.sh

# The app stays in production mode; only this one-off container is in demo mode, to seed.
password="$(openssl rand -hex 12)"
"${c[@]}" run --rm -T -e APP_ENV=demo -e DEMO_PASSWORD="$password" app php artisan db:seed --force
"${c[@]}" exec -T app php artisan stock:reconcile >/dev/null || fail "seeded stock drifts"; echo "ok    seeded stock agrees with the ledger"
# The stateful domain is matched with its port, which is not 443 here.
HTTPS_PORT="$HTTPS_PORT" WEB_DOMAIN="localhost:$HTTPS_PORT" "${c[@]}" up -d --wait app
product="$("${c[@]}" exec -T app php artisan tinker --execute "echo DB::table('stock_levels')->whereRaw('on_hand - reserved > 10')->orderBy('product_id')->value('product_id');" | tr -dc 0-9)"
SMOKE_INSECURE=1 SMOKE_PDF=1 SMOKE_EMAIL=customer@suki.test SMOKE_PASSWORD="$password" SMOKE_PRODUCT="${product:?no product in stock}" scripts/smoke.sh "https://localhost:$HTTPS_PORT"
"${c[@]}" exec -T app php artisan stock:reconcile >/dev/null || fail "stock drifts after an order"; echo "ok    stock still agrees after the order"

echo "-- the web client, signed in as each role, against this stack"
docker build -q -t suki-web --build-arg UID="$(id -u)" --build-arg GID="$(id -g)" docker/web >/dev/null
docker run --rm --network host -e CI=1 -e E2E_BASE_URL="https://localhost:$HTTPS_PORT" -e DEMO_PASSWORD="$password" \
  -v "$PWD:/repo" suki-web sh -c 'pnpm install --frozen-lockfile >/dev/null && pnpm exec playwright test' || fail "web e2e"
echo "ok    web e2e"

echo "-- inside the container"
[ "$("${c[@]}" exec -T app id -u)" != 0 ] || fail "app runs as root"; echo "ok    not root"
# Capture, then grep: with pipefail, `cmd | grep -q` fails whenever grep stops reading before cmd stops writing.
env_vars="$("${c[@]}" exec -T app env)"
! grep -qE '^DB_(OWNER|ROOT)|^MYSQL_ROOT' <<< "$env_vars" || fail "app holds privileged DB credentials"; echo "ok    no owner or root DB credentials"
! "${c[@]}" exec -T app test -e .env || fail ".env in the image"; echo "ok    no .env in the image"
! "${c[@]}" exec -T app test -d vendor/pestphp || fail "dev dependencies in the image"; echo "ok    no dev dependencies"
"${c[@]}" exec -T app php artisan stock:reconcile >/dev/null || fail "stock:reconcile"; echo "ok    stock:reconcile runs as the app role"
[ "$("${c[@]}" ps --status running -q scheduler | wc -l)" = 1 ] || fail "scheduler not running"; echo "ok    scheduler running"
stuck="$("${c[@]}" exec -T scheduler sh -c "touch -d '10 minutes ago' /tmp/stale && find /tmp/stale -mmin -3 | grep -q . && echo fresh || echo stale")"
[ "$stuck" = stale ] || fail "a stale heartbeat looks fresh"; echo "ok    a stale heartbeat is noticed"
schedule="$("${c[@]}" exec -T scheduler php artisan schedule:list)"
grep -q stock:reconcile <<< "$schedule" || fail "reconcile not scheduled: $schedule"; echo "ok    reconcile is scheduled"
grep -q stock:low-digest <<< "$schedule" || fail "low-stock digest not scheduled: $schedule"; echo "ok    the low-stock digest is scheduled"
# The seeded demo has low stock. With no mail server set, the email goes to the worker's log.
"${c[@]}" exec -T app php artisan stock:low-digest >/dev/null
for _ in $(seq 30); do worker_log="$("${c[@]}" logs worker)"; grep -q 'Subject: Low stock' <<< "$worker_log" && break; sleep 1; done
grep -q 'Subject: Low stock' <<< "$worker_log" || fail "the worker didn't send the low-stock digest"; echo "ok    the worker sends the low-stock digest"
denied() { out="$("${c[@]}" exec -T app php artisan tinker --execute "try { DB::unprepared(\"$1\"); echo 'RAN'; } catch (Throwable \$e) { echo str_contains(\$e->getMessage(), 'denied') ? 'DENIED' : \$e->getMessage(); }" 2>&1)"; [[ "$out" == *DENIED* ]] || fail "$1 -> $out"; echo "ok    refused: $1"; }
denied "UPDATE audit_logs SET action = 'x'"
denied "DELETE FROM audit_logs"
denied "CREATE TABLE intruder (id int)"
"${c[@]}" run --rm -T -e DEMO_PASSWORD=x app php artisan db:seed --force >/dev/null 2>&1 && fail "demo seeding ran in production"; echo "ok    demo seeding refused in production"
# DEPLOY.md's first admin: the production way in, since demo seeding is refused. Without a
# terminal, the command reads the password and its confirmation from stdin.
owner_password="$(openssl rand -hex 12)"
printf '%s\n%s\n' "$owner_password" "$owner_password" | "${c[@]}" exec -T app php artisan users:create-admin owner@example.com >/dev/null || fail "users:create-admin"
SMOKE_INSECURE=1 SMOKE_EMAIL=owner@example.com SMOKE_PASSWORD="$owner_password" scripts/smoke.sh "https://localhost:$HTTPS_PORT" >/dev/null || fail "the new admin can't sign in"; echo "ok    users:create-admin makes an admin who can sign in"

echo "-- redeploy keeps data, /up notices a dead database"
WEB_DOMAIN="localhost:$HTTPS_PORT" scripts/deploy.sh >/dev/null
SMOKE_INSECURE=1 SMOKE_PDF=1 SMOKE_EMAIL=admin@suki.test SMOKE_PASSWORD="$password" scripts/smoke.sh "https://localhost:$HTTPS_PORT" | tail -1
"${c[@]}" stop mysql >/dev/null 2>&1
[ "$(curl -sk -o /dev/null -w '%{http_code}' "https://localhost:$HTTPS_PORT/up")" = 500 ] || fail "/up is not 500 without a database"; echo "ok    /up is 500 without a database"
echo "Production stack verified."
