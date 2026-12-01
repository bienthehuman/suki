# Contributing

## Requirements

Docker (with Compose v2) and `make`. Everything else (PHP 8.4, Composer, extensions) runs inside the `app` container, so the host's PHP version doesn't matter.

## Run it

```bash
make up      # build, start, install dependencies, migrate
make test    # full suite against MySQL
make test DB=pgsql   # ... or mariadb, pgsql, sqlsrv (starts that database on demand)
make unit    # unit tests only, no database
make lint    # Pint (format check) + Larastan (level 9)
make fmt     # fix formatting
make openapi # regenerate api/openapi.json after changing the API (and add to docs/API_CHANGELOG.md)
make shell   # shell inside the app container
make down    # stop (keeps data); `make reset` also deletes it
```

| Service | URL on the host |
|---|---|
| API | http://localhost:8280/api/v1 |
| API reference (OpenAPI) | http://localhost:8280/docs/api |
| Mailpit (mail catcher) | http://localhost:8225 |
| MySQL | `127.0.0.1:13306` |
| MariaDB, PostgreSQL, SQL Server (on demand) | `127.0.0.1:13307`, `15432`, `11433` |

Every database has two roles, the same on all four: `suki_owner` (migrations) and `suki_app` (the app and tests). Passwords are in `api/.env.example`. Run migrations with `make migrate`, which uses the owner role. A plain `php artisan migrate` runs as the app role and is refused.

The ports avoid the usual 8000, 8025 and 3306 so Suki runs alongside other projects. Override them in a root `.env` (see `.env.example`).

## Demo logins

`docker compose exec app php artisan db:seed` creates one user per role: `admin@suki.test`, `sales_manager@suki.test`, `sales_rep@suki.test`, `warehouse@suki.test`, `customer@suki.test`, plus `sales_rep2`, `sales_rep3` and `customer2` (another company). The password is `DEMO_PASSWORD` in `api/.env`.

An `api/.env` from before slice 0.5 needs `SANCTUM_STATEFUL_DOMAINS`, `CORS_ALLOWED_ORIGINS` and `DEMO_PASSWORD` copied from `api/.env.example`.

It also adds 320 products with opening stock, 3 price lists and 40 customers, all made up. Running it again adds only what's missing and keeps your edits, except that demo users' names, roles and passwords are reset.

## Workflow

One slice per branch and PR, as planned in [docs/BUILD_PLAN.md](docs/BUILD_PLAN.md). Conventions are in [docs/CONVENTIONS.md](docs/CONVENTIONS.md): conventional-commit PR titles, squash merges, and a "decisions to check" section in every PR.
