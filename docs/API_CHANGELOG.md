# API changelog

Every change to the published contract (`api/openapi.json`) gets an entry here. CI fails a PR that changes the spec without one (`scripts/check-openapi.sh`). The version is `info.version` in `api/config/scramble.php`.

Until v1 ships, minor versions may break. After that, `/api/v1` only grows.

## 0.1.0 (2026-11-29)

- `GET /api/v1`: API name, version and reference link.
- One error shape for every endpoint: `application/problem+json` with `{type, title, status, detail, errors}`.
- Cursor pagination contract for lists: `?cursor=&limit=` → `{data, meta: {next_cursor, prev_cursor, limit}}`.
