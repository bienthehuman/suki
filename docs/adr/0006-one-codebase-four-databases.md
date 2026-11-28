# ADR 0006: One codebase on four databases

- Status: accepted
- Date: 2026-11-28

## Context

The private work this project mirrors spans MySQL, MariaDB, PostgreSQL and SQL Server. Claiming that on a CV is cheap. Proving it is not.

## Decision

The full suite, concurrency tests included, runs against all four in a CI matrix on every push, from the first CI slice. Portability rules are in [DB_PORTABILITY.md](../DB_PORTABILITY.md). Dialect-specific SQL is allowed only behind the `ReportQueries` interface, with one file per dialect and a test that all of them return identical results.

## Consequences

- Some database features are off the table: native enums, querying inside JSON, partial unique indexes, upserts on hot paths.
- CI takes longer (SQL Server especially) and needs a buffer week for dialect issues.
- Every database-related claim in the README links to a green CI job.
