# Suki

[![CI](https://github.com/bienthehuman/suki/actions/workflows/ci.yml/badge.svg)](https://github.com/bienthehuman/suki/actions/workflows/ci.yml)

*Suki* is Filipino for a loyal regular customer: the people a distributor serves every week.

A B2B ordering and inventory platform for a distributor. Customers order against their own prices and credit limits, and stock can never be oversold. This is the public twin of private professional work.

**Status:** phase 0 (foundation). See the [build plan](docs/BUILD_PLAN.md) and the [docs](docs/README.md).

## Stack

A Laravel 13 API (PHP 8.4) is the single source of truth, used by a React + TypeScript web client and, later, a MAUI warehouse app. Every push runs the full test suite on MySQL 8.4, MariaDB 11.8, PostgreSQL 17 and SQL Server 2022. The app connects as a restricted database role that can't alter the schema or rewrite append-only tables.

## Run it

Needs Docker and `make`:

```bash
make up
make test
```

The API is at http://localhost:8280/api/v1, with its OpenAPI reference at http://localhost:8280/docs/api. `make web` starts the web client at http://localhost:8281. See [CONTRIBUTING.md](CONTRIBUTING.md) for every command and port.

To try it without installing anything, [open it in Codespaces](https://codespaces.new/bienthehuman/suki). The demo logins are in [CONTRIBUTING.md](CONTRIBUTING.md#demo-logins).

## Deploy it

See [DEPLOY.md](DEPLOY.md). CI boots the production stack on every pull request.

## Licence

[MIT](LICENSE)
