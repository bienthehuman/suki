#!/usr/bin/env bash
# Smoke test against a running deployment, from the outside.
# Usage: smoke.sh <base-url>   SMOKE_EMAIL/SMOKE_PASSWORD add the login checks.
# SMOKE_PRODUCT=<id> also places a real order for 1 unit of it, as a customer login.
# SMOKE_PDF=1 fails the run if the login sees no invoice to render as a PDF.
# SMOKE_INSECURE=1 accepts the self-signed certificate used for localhost.
set -euo pipefail
base="${1:?usage: smoke.sh <base-url>}"
tmp="$(mktemp -d)"; trap 'rm -r -- "$tmp"' EXIT
jar="$tmp/jar"; fails=0
curl_() { curl -sS --max-time 20 ${SMOKE_INSECURE:+-k} "$@"; }
check() { if [ "$2" = "$3" ]; then echo "ok    $1"; else echo "FAIL  $1: expected [$3], got [$2]"; fails=$((fails + 1)); fi; }
status() { curl_ -o /dev/null -w '%{http_code}' "$@" || true; }
has() { grep -qiE "$2" "$1" && echo yes || echo no; }

check "GET /up" "$(status "$base/up")" 200
curl_ -D "$tmp/h" -o "$tmp/meta" "$base/api/v1"
check "meta names the app" "$(has "$tmp/meta" '"name":"Suki"')" yes
check "HSTS" "$(has "$tmp/h" '^strict-transport-security: max-age=')" yes
check "CSP" "$(has "$tmp/h" "^content-security-policy: default-src 'none'")" yes
check "no X-Powered-By" "$(has "$tmp/h" '^x-powered-by')" no
check "API reference" "$(status "$base/docs/api")" 200
curl_ -o "$tmp/docs" "$base/docs/api"
check "no dev tools on the reference" "$(has "$tmp/docs" '_scramble/dev-tools')" no
check "/me needs a login" "$(status "$base/api/v1/me")" 401
curl_ -o "$tmp/404" "$base/api/v1/nope"
check "errors are problems" "$(has "$tmp/404" 'problems.{1,2}not-found')" yes
check "no debug details" "$(has "$tmp/404" '"debug"|/app/vendor')" no
check ".env is not served" "$(status "$base/.env")" 404

# The web client, from the same origin: its own CSP, allowing only itself.
curl_ -D "$tmp/wh" -o "$tmp/index" "$base/"
check "web app is served" "$(has "$tmp/index" '<div id="root">')" yes
check "web CSP is same-origin only" "$(has "$tmp/wh" "^content-security-policy: default-src 'self'; script-src 'self'; style-src 'self'( 'sha256-[A-Za-z0-9+/=]+')?;")" yes
check "web CSP allows nothing inline" "$(has "$tmp/wh" 'unsafe-inline|unsafe-eval')" no
check "web HSTS" "$(has "$tmp/wh" '^strict-transport-security: max-age=')" yes
check "web sends its referrer only to itself" "$(has "$tmp/wh" '^referrer-policy: same-origin')" yes
check "index.html is never cached stale" "$(has "$tmp/wh" '^cache-control: no-cache')" yes
curl_ -D "$tmp/rh" -o "$tmp/route" "$base/orders?status=draft"
check "an app route gets the app" "$(has "$tmp/route" '<div id="root">')" yes
asset="$(grep -oE '/assets/index-[A-Za-z0-9_-]+\.js' "$tmp/index" | head -1)"
curl_ -D "$tmp/ah" -o /dev/null "$base${asset:-/assets/missing.js}"
check "hashed assets are cached for a year" "$(has "$tmp/ah" '^cache-control: public, max-age=31536000, immutable')" yes
check "a dotfile under the app is not served" "$(status "$base/assets/.secret")" 404

if [ -n "${SMOKE_EMAIL:-}" ]; then
  o="Origin: $base"; j="Content-Type: application/json"
  printf '{"email":"%s","password":"%s"}' "$SMOKE_EMAIL" "${SMOKE_PASSWORD:?}" > "$tmp/body"
  check "login without CSRF is refused" "$(status -H "$o" -H "$j" -d "@$tmp/body" "$base/api/v1/auth/login")" 419
  curl_ -D "$tmp/ch" -o /dev/null -c "$jar" -H "$o" "$base/sanctum/csrf-cookie"
  check "session cookie is Secure" "$(has "$tmp/ch" 'suki-session=.*; secure.*; httponly')" yes
  raw="$(awk '/XSRF-TOKEN/{print $7}' "$jar")"; xsrf="$(printf '%b' "${raw//%/\\x}")"
  check "login" "$(status -b "$jar" -c "$jar" -H "$o" -H "$j" -H "X-XSRF-TOKEN: $xsrf" -d "@$tmp/body" "$base/api/v1/auth/login")" 200
  curl_ -o "$tmp/me" -b "$jar" -H "$o" "$base/api/v1/me"
  check "/me is that user" "$(has "$tmp/me" "\"email\":\"$SMOKE_EMAIL\"")" yes

  # An invoice PDF, through Gotenberg: a signed link, then the file without the session.
  curl_ -o "$tmp/inv" -b "$jar" -H "$o" "$base/api/v1/invoices?limit=1"
  inv="$(grep -oE '^\{"data":\[\{"id":[0-9]+' "$tmp/inv" | grep -oE '[0-9]+$' || true)"
  if [ -n "$inv" ]; then
    curl_ -o "$tmp/link" -b "$jar" -H "$o" "$base/api/v1/invoices/$inv/pdf"
    path="$(sed -E 's/.*"url":"([^"]+)".*/\1/; s#\\/#/#g' "$tmp/link")"
    curl_ -D "$tmp/ph" -o "$tmp/pdf" "$base$path"
    check "invoice PDF is a PDF" "$(head -c 5 "$tmp/pdf")" "%PDF-"
    check "invoice PDF is served inline" "$(has "$tmp/ph" '^content-disposition: inline; filename="INV-')" yes
    check "invoice PDF is not cached" "$(has "$tmp/ph" '^cache-control: .*no-store')" yes
    last="${path: -1}"; [ "$last" = 0 ] && swap=1 || swap=0
    check "an altered PDF link is refused" "$(status "$base${path%?}$swap")" 403
  elif [ -n "${SMOKE_PDF:-}" ]; then
    check "there is an invoice to render" none "an invoice"
  fi

  if [ -n "${SMOKE_PRODUCT:-}" ]; then
    raw="$(awk '/XSRF-TOKEN/{print $7}' "$jar")"; xsrf="$(printf '%b' "${raw//%/\\x}")" # login renewed it
    send() { curl_ -b "$jar" -H "$o" -H "$j" -H "X-XSRF-TOKEN: $xsrf" -d "$1" -o "$tmp/order" -w '%{http_code}' "$base/api/v1/$2" || true; }
    check "draft an order" "$(send "{\"lines\":[{\"product_id\":$SMOKE_PRODUCT,\"qty\":1}]}" orders)" 201
    id="$(sed -E 's/^\{"data":\{"id":([0-9]+).*/\1/' "$tmp/order")"
    check "submit it" "$(send '{"version":1}' "orders/$id/submit")" 200
    check "it is approved, with a total" "$(has "$tmp/order" '"status":"approved".*"total":\{"amount":[1-9]')" yes
    check "submitting it again is a conflict" "$(send '{"version":1}' "orders/$id/submit")" 409
  fi
fi

[ "$fails" -eq 0 ] && echo "Smoke test passed." || { echo "$fails check(s) failed."; exit 1; }
