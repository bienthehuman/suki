#!/usr/bin/env bash
# OpenAPI drift check (docs/API.md). Used by the `openapi` CI job.
#  1. The committed api/openapi.json matches what the code generates.
#  2. With a base ref (on PRs): a change to the spec comes with an entry in
#     docs/API_CHANGELOG.md, because clients (the MAUI app) generate from it.
set -euo pipefail

base="${1:-}"

make openapi

if ! git diff --quiet -- api/openapi.json; then
  echo "::error file=api/openapi.json::The OpenAPI spec is out of date. Run 'make openapi' and commit api/openapi.json."
  git --no-pager diff --stat -- api/openapi.json
  exit 1
fi

if [ -n "$base" ]; then
  changed="$(git diff --name-only "$base"...HEAD)"
  if grep -qx 'api/openapi.json' <<<"$changed" && ! grep -qx 'docs/API_CHANGELOG.md' <<<"$changed"; then
    echo "::error file=docs/API_CHANGELOG.md::api/openapi.json changed. Add an entry to docs/API_CHANGELOG.md."
    exit 1
  fi
fi

echo "OpenAPI spec is current."
