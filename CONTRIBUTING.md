# Contributing

## Requirements

Docker (with Compose v2) and `make`. Everything else runs in containers: PHP 8.4 and Composer in `app`, and Node 24, pnpm and Playwright's Chromium in `web`. The host's PHP and Node versions don't matter.

## Run it

```bash
make up      # build, start, install dependencies, migrate
make test    # full suite against MySQL
make test DB=pgsql   # ... or mariadb, pgsql, sqlsrv (starts that database on demand)
make coverage       # the full suite on MySQL with coverage (pcov), and app/Actions checked against its floor
make unit    # unit tests only, no database
make lint    # Pint (format check) + Larastan (level 9)
make fmt     # fix formatting
make openapi # regenerate api/openapi.json after changing the API (and add to docs/API_CHANGELOG.md)
make shell   # shell inside the app container
make down    # stop (keeps data); `make reset` also deletes it

make web        # the web client's dev server, after `make up`
make web-check  # web: format check, lint, typecheck, unit tests, production build
make web-fmt    # web: fix formatting
make e2e        # Playwright with the axe gate, light and dark, desktop and phone, on its own database; needs `make up`
make e2e-db     # only rebuild and seed e2e's database and start its API (`make e2e` does this first)
```

`make e2e` never touches the dev database. It rebuilds `suki_e2e` (migrate, then the demo seed), clears e2e's own Redis cache, and starts `api-e2e`, the same API on that database (`compose.yaml`, profile `e2e`, no host port). Then Playwright runs against a production build that proxies `/api` there. Each run starts from the same data, and the reset takes about a minute. To look at what a run left behind, query `suki_e2e`, e.g. `docker compose exec mysql mysql -uroot -proot suki_e2e`.

The web client's dev server proxies `/api` and `/sanctum` to the API, so the browser sees one origin, as it will in production. The style guide is at http://localhost:8281/style-guide. It's built into dev and e2e builds only.

| Service | URL on the host |
|---|---|
| API | http://localhost:8280/api/v1 |
| API reference (OpenAPI) | http://localhost:8280/docs/api |
| Web client (`make web`) | http://localhost:8281 |
| Mailpit (mail catcher) | http://localhost:8225 |
| MySQL | `127.0.0.1:13306` |
| MariaDB, PostgreSQL, SQL Server (on demand) | `127.0.0.1:13307`, `15432`, `11433` |

Every database has two roles, the same on all four: `suki_owner` (migrations) and `suki_app` (the app and tests). Passwords are in `api/.env.example`. Run migrations with `make migrate`, which uses the owner role. A plain `php artisan migrate` runs as the app role and is refused.

Queued jobs and emails run in the `queue` service, and every email lands in Mailpit. To see the low-stock digest without waiting for 7:00, run `docker compose exec app php artisan stock:low-digest`.

The ports avoid the usual 8000, 8025, 3306 and 5173 so Suki runs alongside other projects. Override them in a root `.env` (see `.env.example`).

## Demo logins

`docker compose exec app php artisan db:seed` creates one user per role: `admin@suki.test`, `sales_manager@suki.test`, `sales_rep@suki.test`, `warehouse@suki.test`, `customer@suki.test`, plus `sales_rep2`, `sales_rep3` and `customer2` (another company). The password is `DEMO_PASSWORD` in `api/.env`.

An `api/.env` from before slice 0.5 needs `SANCTUM_STATEFUL_DOMAINS`, `CORS_ALLOWED_ORIGINS` and `DEMO_PASSWORD` copied from `api/.env.example`.

It also adds 320 products with opening stock, 3 price lists and 40 customers, all made up. Running it again adds only what's missing and keeps your edits, except that demo users' names, roles and passwords are reset.

## Workflow

One slice per branch and PR, as planned in [docs/BUILD_PLAN.md](docs/BUILD_PLAN.md). Conventions are in [docs/CONVENTIONS.md](docs/CONVENTIONS.md): conventional-commit PR titles, squash merges, and a "decisions to check" section in every PR.
