# Contributing

## Requirements

Docker (with Compose v2) and `make`. Everything else (PHP 8.4, Composer, extensions) runs inside the `app` container, so the host's PHP version doesn't matter.

## Run it

```bash
make up      # build, start, install dependencies, migrate
make test    # Pest, against MySQL
make lint    # Pint (format check) + Larastan (level 9)
make fmt     # fix formatting
make shell   # shell inside the app container
make down    # stop (keeps data); `make reset` also deletes it
```

| Service | URL on the host |
|---|---|
| API | http://localhost:8280 |
| Mailpit (mail catcher) | http://localhost:8225 |
| MySQL | `127.0.0.1:13306`, user `suki` / `secret` |

The ports avoid the usual 8000, 8025 and 3306 so Suki runs alongside other projects. Override them with `APP_PORT`, `MAILPIT_PORT` and `MYSQL_PORT`.

## Workflow

One slice per branch and PR, as planned in [docs/BUILD_PLAN.md](docs/BUILD_PLAN.md). Conventions are in [docs/CONVENTIONS.md](docs/CONVENTIONS.md): conventional-commit PR titles, squash merges, and a "decisions to check" section in every PR.
