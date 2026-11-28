# Suki

*Suki* is Filipino for a loyal regular customer: the people a distributor serves every week.

A B2B ordering and inventory platform for a distributor. Customers order against their own prices and credit limits, and stock can never be oversold. This is the public twin of private professional work.

**Status:** phase 0 (foundation). See the [build plan](docs/BUILD_PLAN.md) and the [docs](docs/README.md).

## Stack

A Laravel 13 API (PHP 8.4) is the single source of truth, used by a React + TypeScript web client and, later, a MAUI warehouse app. The test suite is built to run on MySQL, MariaDB, PostgreSQL and SQL Server.

## Run it

Needs Docker and `make`:

```bash
make up
make test
```

The API is at http://localhost:8280. See [CONTRIBUTING.md](CONTRIBUTING.md) for every command and port.

## Licence

[MIT](LICENSE)
