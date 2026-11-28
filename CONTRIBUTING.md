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

## Workflow

One slice per branch and PR, as planned in [docs/BUILD_PLAN.md](docs/BUILD_PLAN.md). Conventions are in [docs/CONVENTIONS.md](docs/CONVENTIONS.md): conventional-commit PR titles, squash merges, and a "decisions to check" section in every PR.
