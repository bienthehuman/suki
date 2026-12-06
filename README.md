# Suki

[![MySQL 8.4](https://github.com/bienthehuman/suki/actions/workflows/mysql.yml/badge.svg?branch=main)](https://github.com/bienthehuman/suki/actions/workflows/mysql.yml?query=branch%3Amain) [![MariaDB 11.8](https://github.com/bienthehuman/suki/actions/workflows/mariadb.yml/badge.svg?branch=main)](https://github.com/bienthehuman/suki/actions/workflows/mariadb.yml?query=branch%3Amain) [![PostgreSQL 17](https://github.com/bienthehuman/suki/actions/workflows/postgresql.yml/badge.svg?branch=main)](https://github.com/bienthehuman/suki/actions/workflows/postgresql.yml?query=branch%3Amain) [![SQL Server 2022](https://github.com/bienthehuman/suki/actions/workflows/sqlserver.yml/badge.svg?branch=main)](https://github.com/bienthehuman/suki/actions/workflows/sqlserver.yml?query=branch%3Amain) [![Larastan](https://github.com/bienthehuman/suki/actions/workflows/larastan.yml/badge.svg?branch=main)](https://github.com/bienthehuman/suki/actions/workflows/larastan.yml?query=branch%3Amain) [![Pint](https://github.com/bienthehuman/suki/actions/workflows/pint.yml/badge.svg?branch=main)](https://github.com/bienthehuman/suki/actions/workflows/pint.yml?query=branch%3Amain) [![CI](https://github.com/bienthehuman/suki/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/bienthehuman/suki/actions/workflows/ci.yml?query=branch%3Amain)

This project mirrors private professional work, rebuilt in public with made-up data.

Suki is a B2B ordering and inventory platform for a distributor. Customers order at their own prices and within their credit limits, warehouses pick and ship by scanning, and stock is never oversold, even when twenty people order the last five units at once. *Suki* is Filipino for a loyal regular customer: the people a distributor serves every week.

<!-- demo-video: replace this line with the link to the 3-minute demo before tagging v1.0.0 -->
**Demo video:** coming with v1.0.0.

## Try it

**In the browser, with nothing to install:** [![Open in GitHub Codespaces](https://github.com/codespaces/badge.svg)](https://codespaces.new/bienthehuman/suki). The first start builds the stack and seeds the demo data, which takes a few minutes. Then open the **Suki web** port (8281) and sign in as any role:

| Role | Login | What to try |
|---|---|---|
| Customer | `customer@suki.test` | Browse the catalog at your prices, fill the cart, submit, follow the order |
| Sales rep | `sales_rep@suki.test` | Order for one of your customers, at their prices |
| Sales manager | `sales_manager@suki.test` | Approve orders over the credit limit, invoice shipped ones, read the reports |
| Warehouse | `warehouse@suki.test` | Claim a pick list, scan, pack and ship (best on a phone-sized window) |
| Admin | `admin@suki.test` | Products, price lists, warehouses, users, stock corrections, the audit log |

The password for every demo login is `password`. The data is made up: 320 products, 40 customers, three price lists, two warehouses, and six months of orders and invoices.

**On your machine,** with Docker and `make`:

```bash
make up && make web
```

The web app is at http://localhost:8281, the API at http://localhost:8280/api/v1, and its OpenAPI reference at http://localhost:8280/docs/api. [CONTRIBUTING.md](CONTRIBUTING.md) lists every command and port; `make test DB=pgsql` runs the suite on another database.

## How it fits together

```mermaid
flowchart LR
    subgraph Clients
        WEB[React web app<br/>customer, sales, warehouse, admin]
        MAUI[MAUI warehouse app<br/>separate repo, later]
    end
    subgraph API[Laravel API /api/v1]
        HTTP[Controllers<br/>thin] --> ACT[Actions<br/>business rules + transactions]
        JOB[Queued jobs<br/>imports, low-stock email] --> ACT
        CLI[Artisan commands<br/>stock:reconcile, reports] --> ACT
        ACT --> DB[(MySQL / MariaDB /<br/>PostgreSQL / SQL Server)]
    end
    WEB -- Sanctum cookie --> HTTP
    MAUI -- device token +<br/>Idempotency-Key --> HTTP
    ACT -. queue, cache .-> REDIS[(Redis)]
```

One Laravel 13 API (PHP 8.4) holds every business rule, in one action class per operation (`api/app/Actions`). The React + TypeScript web client and the planned warehouse app are both clients of it. The app connects as a restricted database role that can't change the schema or rewrite append-only tables, such as the stock ledger and the audit log. More in [ARCHITECTURE.md](docs/ARCHITECTURE.md) and the [docs index](docs/README.md).

## Guarantees

Each one is a test that runs on all four databases on every push. The concurrency tests start real parallel processes against a real database, not mocks.

| Guarantee | How | Test |
|---|---|---|
| **No overselling.** 20 parallel orders for the last 5 units reserve exactly 5; the rest get 409 | A conditional `UPDATE … WHERE on_hand - reserved >= qty` ([ADR 0003](docs/adr/0003-conditional-update-for-reservations.md)). The test also shows a naive version overselling | [`ReservationRaceTest`](api/tests/Concurrency/ReservationRaceTest.php) and [`SubmitRaceTest`](api/tests/Concurrency/SubmitRaceTest.php), "T1" |
| **No deadlocks between orders.** Two orders that list the same products in opposite order both finish | Stock rows are locked in product order | [`ReservationRaceTest`](api/tests/Concurrency/ReservationRaceTest.php), "T2" |
| **Credit is enforced under concurrency.** Two orders that each fit but together exceed the limit: one approved, one waits | The customer row is locked before anything is read ([`CustomerTransaction`](api/app/Actions/Credit/CustomerTransaction.php)) | [`CreditRaceTest`](api/tests/Concurrency/CreditRaceTest.php), "T3" |
| **Prices are frozen at submit.** A later price-list change doesn't touch a submitted order | Lines store their resolved price when the order is submitted | [`PriceOrderTest`](api/tests/Feature/Pricing/PriceOrderTest.php), "T4" |
| **The stock ledger always adds up.** After a random workload, `on_hand` equals the sum of movements for every product | Only one action writes movements and `on_hand`; the ledger is append-only for the app's database role ([ADR 0001](docs/adr/0001-stock-ledger-not-editable-quantity.md)) | [`LedgerTest`](api/tests/Feature/Stock/LedgerTest.php), "T7" |
| **Customers see only their own company.** Another company's order by id is a 404 that leaks nothing | Scope is applied before permission, on every route with an id | [`ScopeTest`](api/tests/Feature/Auth/ScopeTest.php), "T8" |
| **A retried warehouse request runs once.** 10 copies of one ship request at once ship once, and all get the same answer | `Idempotency-Key` on warehouse POSTs | [`IdempotencyTest`](api/tests/Feature/Http/IdempotencyTest.php) and [`LifecycleRaceTest`](api/tests/Concurrency/LifecycleRaceTest.php), "T9" |

All 14 acceptance tests are listed in the [build plan](docs/BUILD_PLAN.md#acceptance-tests). Line coverage of `app/Actions` is measured on every push, and CI fails below 95%; it's 99.1% today.

## One codebase, four databases

The same code and migrations pass the full suite on MySQL 8.4, MariaDB 11.8, PostgreSQL 17 and SQL Server 2022, one badge each above. Each CI job prints the exact server version it ran against. The only dialect-specific SQL is in the reports, one file per dialect, and a test proves they give identical results. Their execution plans, taken on 60,000 invoices, are committed next to them. [DB_PORTABILITY.md](docs/DB_PORTABILITY.md) has the details, including where the four disagree.

## What I'd do next at scale

- **Multi-warehouse allocation.** Today an order ships from one warehouse: the customer's home warehouse, or another a rep picks. Next would be splitting an order across warehouses, or choosing the nearest one with stock.
- **Read replicas for reports.** Reports run on the primary. They already sit behind one interface (`ReportQueries`), so moving them to a read connection is a binding change plus a note on replica lag.
- **Event-driven notifications.** The only email today is the daily low-stock digest. Domain events (approved, shipped, invoiced) would feed queued notifications to buyers, and webhooks for their systems.
- **Partitioning the append-only tables.** `stock_movements` and `audit_logs` only grow; partitioning by month would keep them fast and make archiving simple.

## Non-goals

- **Payments:** invoices are marked paid by staff; no card or bank integration.
- **Shipping carriers:** shipping is a status and a stock movement, with no rates, labels or tracking.
- **Multi-currency:** one currency, the Philippine peso, held as integer centavos.
- **Accounting and general ledger:** no journals or credit notes; invoices and aging are as far as it goes.
- **Multi-tenant SaaS:** one distributor per deployment.

## Deploy it

[DEPLOY.md](DEPLOY.md) covers the production stack: `compose.prod.yaml` behind Caddy with HTTPS, a queue worker and a scheduler. CI boots that stack on every pull request and runs the whole e2e suite against it. Nothing is hosted ([ADR 0007](docs/adr/0007-codespaces-demo-no-paid-host.md)); Codespaces is the demo.

## Licence

[MIT](LICENSE)
