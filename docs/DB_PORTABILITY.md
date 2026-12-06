# Database portability

> Status: **accepted** (2026-11-28). Image tags will be confirmed and pinned in slice 0.3.

The same codebase runs and passes the full test suite on MySQL, MariaDB, PostgreSQL and SQL Server. CI proves it on every push. This is the project's strongest evidence of hands-on work across these databases.

## CI matrix

One GitHub Actions job per database, each running that database as a service container. Every test runs on every database, **including the concurrency tests**. Each database has its own workflow file, so the README can show a badge per database; the job names, which are the required checks, didn't change.

| Job name (a required check) | Workflow | Image | Notes |
|---|---|---|---|
| `test (mysql)` | `mysql.yml` | `mysql:8.4` (LTS) | Primary. CHECK constraints enforced since 8.0.16. Runs `make coverage`: the same suite, with line coverage of `app/Actions` on the job's summary and a 95% floor |
| `test (mariadb)` | `mariadb.yml` | `mariadb:11.8` (LTS) | |
| `test (pgsql)` | `postgresql.yml` | `postgres:17` | |
| `test (sqlsrv)` | `sqlserver.yml` | `mcr.microsoft.com/mssql/server:2022-latest` | `pdo_sqlsrv` and the ODBC driver are in the app image. The slowest job. Plain READ COMMITTED, the strict case |
| `test (sqlsrv, snapshot)` | `sqlserver.yml` | Same | READ COMMITTED SNAPSHOT on, as recommended for deployments (`make test DB=sqlsrv SNAPSHOT=1`) |
| `unit` | `ci.yml` | — | Fast unit tests that never touch a database |
| `pint`, `larastan` | `pint.yml`, `larastan.yml` | — | Format check and static analysis (level 9) |

Each job prints the exact server version it ran against (its "Database version" step).

CI and local runs use the same command: `make test DB=pgsql` (and so on) starts the matching container from its `compose.yaml` profile, runs `db:bootstrap`, then the suite inside the app container. The tests themselves run as the restricted app role (see [ARCHITECTURE.md › Database roles](ARCHITECTURE.md#database-roles)).

## Rules that keep it portable

| Area | Where the four differ | Rule |
|---|---|---|
| Reservations | — | The conditional `UPDATE ... WHERE on_hand - reserved >= ?` works the same everywhere. That's why it was chosen ([ADR 0003](adr/0003-conditional-update-for-reservations.md)) |
| Row locks | `FOR UPDATE` on MySQL, MariaDB and PostgreSQL; lock hints on SQL Server | Always `lockForUpdate()`. Laravel writes the right syntax for each |
| Isolation | MySQL and MariaDB default to REPEATABLE READ; PostgreSQL and SQL Server to READ COMMITTED | Correctness never depends on the default level. Writes use `DB::transaction(fn, attempts: 3)` so deadlocks retry |
| CHECK constraints | Enforced on all four | The last line of defence. A test proves each one fires |
| Enums and JSON | Native types differ | Statuses are strings plus a CHECK. JSON holds audit data only and is never queried inside |
| Text matching | MySQL and MariaDB collations are case-insensitive by default; PostgreSQL isn't | SKUs and barcodes upper-cased on write. Catalog search lower-cases both sides. A search test runs on all four |
| Partial and filtered unique indexes | Supported on PostgreSQL and SQL Server only | Not used. "One live invoice per order" is enforced in the action under a lock |
| Reads after a lock | Inside a transaction, MySQL serves plain reads from a snapshot that may predate the lock; MariaDB 11.6+ refuses a locking read from such a snapshot (error 1020, retried; 3 attempts can run out under contention) | Decide on values from a *locking* read, or let a unique key decide (`stock_reversals`). In a transaction that reserves, reserve first and read afterwards |
| Reads *before* a lock | A plain read before the customer lock fixes the snapshot on MySQL, so the exposure misses the order we waited for; MariaDB refuses and retries | `CustomerTransaction` opens its own transaction, locks first, and refuses to run inside another |
| Reads and other writers | SQL Server's READ COMMITTED takes read locks: a sum waits for rows it only scans past. The other three read without locking | Read and decide first, write last. A race test with rivals on separate customers proves it |
| Foreign keys | MySQL and MariaDB index them; PostgreSQL and SQL Server don't | Index the ones we look up by |
| BIGINT results | SQL Server returns them as strings | Cast every id and quantity on the model; `SchemaTest` checks each documented integer |
| Nullable unique columns | SQL Server allows one NULL; the others allow many | Not used |
| NULL in a CHECK | All four *accept* a row when the CHECK evaluates to NULL | Spell out `IS NOT NULL` in every branch |
| Unsigned integers | `on_hand - reserved` fails on MySQL if unsigned; PostgreSQL and SQL Server have none | Quantities are signed, with a CHECK |
| Upserts | Syntax and lock behaviour differ | Avoided on hot paths: `stock_levels` rows are created up front ([DATA_MODEL.md](DATA_MODEL.md)) |
| Sequences | Each dialect has its own | `number_sequences` table with `lockForUpdate()` |
| Grants | Syntax differs, and so does what survives `DROP TABLE` | `App\Support\Database\DatabaseRoles` holds one implementation per dialect, re-applied after every migration run. MySQL and MariaDB need a database-level `SELECT` before the app role can even connect, and keep table grants after a drop (so they're reset first). PostgreSQL uses schema-wide grants plus `REVOKE` on append-only tables. SQL Server uses a schema grant plus `DENY`. `AppRoleGrantsTest` proves it on all four |
| Reports | Date bucketing and some functions differ | One `ReportQueries` interface (`app/Reports`), one SQL file per report per dialect in `app/Reports/sql/<dialect>/` (MariaDB uses MySQL's), and `ReportResultsTest` asserting the same written-out results on all four, from rows on every edge: Manila month boundaries, days late around each bucket, paid and void invoices. Rows are sorted in PHP, since the four collate names differently. Manila is UTC+8 with no daylight saving, so the SQL adds 8 hours |
| Identifiers | Reserved words differ (`order`, `user`, `count`) | Table names are plural and column names avoid reserved words |

## SQL Server: READ COMMITTED SNAPSHOT

SQL Server's default READ COMMITTED takes read locks: a read waits for rows another transaction is changing, even rows it only scans past. The other three databases read the last committed version instead. READ COMMITTED SNAPSHOT makes SQL Server do the same.

- **The code is written for the strict default.** Actions lock first, read and decide, and write last (docs/LIFECYCLE.md). The main `sqlsrv` job runs that way, and a test fails on any read of order tables after a write, so ordering mistakes still show up.
- **For a SQL Server deployment, turn it on.** List pages then never wait on writers, and a whole class of deadlocks goes away. Locking reads (`lockForUpdate`) still read the latest data, so every guarantee holds. The `test (sqlsrv, snapshot)` job proves the full suite passes that way too.
- **Turning it on needs the database to itself for a moment:** `ALTER DATABASE [suki] SET READ_COMMITTED_SNAPSHOT ON WITH ROLLBACK IMMEDIATE`. In dev and CI, `db:bootstrap` sets it from `DB_READ_COMMITTED_SNAPSHOT`, and turns it back off when that isn't set.
- **Cost:** row versions are kept in `tempdb`.

## Execution plans (v1 bonus)

`php artisan report:ar-aging --plan` and `report:sales-by-customer --plan` save the execution plan of each report query on the current database. The plans are actual plans: the query runs.

- PostgreSQL: `EXPLAIN (ANALYZE, BUFFERS)`, after `VACUUM ANALYZE`. Index-only scans need the visibility map, which autovacuum keeps in production.
- MySQL: `EXPLAIN ANALYZE`. MariaDB: `ANALYZE FORMAT=JSON`. Both after `ANALYZE TABLE`.
- SQL Server: the showplan XML from `SET STATISTICS XML ON`, after `UPDATE STATISTICS … WITH FULLSCAN`.

They run on the owner connection, because SQL Server needs SHOWPLAN, which the app role doesn't have.

`make plans` saves all four into `api/app/Reports/plans/<connection>/`, where they are committed. Each database gets its own `suki_plans` database with the demo seed plus `PlanVolumeSeeder`:
- 2,000 customers and 60,000 invoices over three years;
- about one invoice in thirteen still open.

On the demo seed alone (about 200 invoices), every plan is a full scan. Timings in the files are from one dev machine; what matters is the access path.

What the plans show (60,000 invoices):

| Query | Reads | Index |
| --- | --- | --- |
| Receivables aging | The open invoices only (4,687). SQL Server scans the clustered index instead: fetching 4,687 rows by key costs it more than reading the whole table, and it suggests no index | `invoices (paid_at, voided_at, due_date)`, from 1.3 |
| Sales by customer, 12 months | The year's unvoided invoices only (18,357), from the index alone: MySQL and MariaDB use a covering range scan, PostgreSQL an index-only scan, SQL Server an index seek. Without it, all four scanned every invoice | `invoices (voided_at, issued_at, order_id, amount)`, from 2E.3. The column order is SQL Server's suggestion: the equality first, then the range |

`ReportCommandsTest` checks that the committed plans name these indexes, so a plan saved without them fails. It also saves the plans on each database in CI, to prove the commands work everywhere. Re-run `make plans` when a report query or its indexes change.

## Known risks

The buffer week in the original plan exists for these:

- **SQL Server.** Lock escalation under the concurrency tests, `increment()` with `whereRaw` under lock hints, and slow container start-up in CI.
- **MariaDB.** Diverges from MySQL on JSON (stored as `LONGTEXT`) and on `EXPLAIN ANALYZE`.
- **Collation.** SQL Server's default is case-insensitive, like MySQL's, so the search test must cover all four.
