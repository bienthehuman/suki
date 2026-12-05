# Architecture

> Status: **accepted** (2026-11-28).

## Shape

API-first client–server. One Laravel API is the single source of truth, and every business rule lives there, so no client can bypass it.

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

## Stack

| Layer | Choice | Version policy |
|---|---|---|
| Language | PHP 8.4 in Docker and CI | Pinned in `composer.json` `config.platform` and the Dockerfile |
| API | Laravel 13, versioned under `/api/v1` | Current major |
| Auth | Sanctum: SPA cookies for the web, personal access tokens for devices | |
| Database | MySQL 8.4 LTS (primary), MariaDB, PostgreSQL, SQL Server | Versions in [DB_PORTABILITY.md](DB_PORTABILITY.md). SQLite only for fast unit tests |
| Queue and cache | Redis; `queue:work` in its own `worker` container (Horizon when there is more than one queue to watch) | Database queue driver as the small-setup fallback |
| Web client | React + TypeScript + Vite, TanStack Query, React Router, React Aria Components, Tailwind CSS v4 on design tokens | Node version in `.nvmrc`. Visual rules in [DESIGN_SYSTEM.md](DESIGN_SYSTEM.md) |
| OpenAPI | Scramble, spec committed at `api/openapi.json` | CI fails on drift without a version note |
| PDFs | Blade view rendered by Gotenberg (Chromium), its own container with no published port | Made on request and streamed through a signed, expiring link, never stored |
| Quality | Pest 5, Larastan (level 9), Pint, Vitest, Playwright + axe | |
| Infra | Docker Compose, GitHub Actions, devcontainer for Codespaces | |

## Repository layout

```
/
├─ api/                      Laravel app
│  ├─ app/
│  │  ├─ Actions/            one class per business operation (the folder a reviewer reads)
│  │  │  ├─ Orders/          CreateDraftOrder, ReplaceDraftLines, SubmitOrder, ApproveOrder, ...
│  │  │  ├─ Stock/           PostStockMovement, ReserveStock, ReleaseStock, RecordCount, ...
│  │  │  └─ Invoices/        InvoiceOrder, MarkInvoicePaid, VoidInvoice
│  │  ├─ Domain/             value objects and rules with no I/O: Money, PriceResolver, OrderTransitions
│  │  ├─ Http/               thin controllers, form requests, resources, middleware,
│  │  │                      Problems/ (error catalog + renderer), Pagination/ (CursorPage)
│  │  ├─ Policies/
│  │  ├─ Reports/            ReportQueries interface + one implementation per dialect
│  │  ├─ Auth/               Permission enum, RolePermissions
│  │  └─ Support/            infrastructure: Database/ (roles and grants), OpenApi/ (Scramble extensions)
│  ├─ database/              migrations, seeders, factories, db-init/ (role scripts per dialect)
│  └─ tests/                 Unit, Feature, Concurrency (real parallel processes)
├─ web/                      React app
├─ docs/                     this folder
├─ docker/                   Dockerfiles, compose overrides
├─ compose.yaml              dev stack
├─ compose.prod.yaml         production stack (booted and smoke-tested in CI)
└─ .devcontainer/
```

## Action classes

- One class per business operation, with one public `handle()` method.
- **Each action owns its transaction**: `DB::transaction(fn, attempts: 3)`, so a deadlock retries instead of failing. Actions called from inside another action (for example `ReserveStock` inside `SubmitOrder`) join the outer transaction and never open their own. `ReserveStock` and `ReleaseStock` refuse to run outside one.
- **Each action writes its own audit log row** inside the same transaction.
- Controllers, jobs, commands, seeders and tests all call the same actions. The seeder builds six months of history through the actions with a fixed clock, so the demo data obeys every invariant.
- Business-rule failures throw domain exceptions (`InsufficientStock`, `InvalidTransition`, `CreditCheckFailed`, ...), which one exception handler maps to the error shape in [API.md](API.md).

## Concurrency strategy

| Problem | Mechanism | Test |
|---|---|---|
| Overselling | Atomic conditional `UPDATE stock_levels SET reserved = reserved + ? WHERE on_hand - reserved >= ?` (measured results in [ADR 0003](adr/0003-conditional-update-for-reservations.md#evidence)) | 1 |
| Deadlocks between multi-line orders | Lock rows in one global order: customers → stock_levels by product_id → orders → pick lists | 2 |
| Two orders both passing the credit check | `CustomerTransaction`: `lockForUpdate()` on the customer row, as the first statement of the transaction, before computing exposure | 3 |
| Lost updates on draft edits | `orders.version` checked on `PUT /lines` (409 on mismatch) | — |
| Mobile retries | Idempotency-Key middleware (v1) | 9 |
| Last line of defence | CHECK constraints on `stock_levels` | All |

The concurrency tests run real parallel PHP processes against a real database in CI, because Laravel's in-process HTTP tests run one at a time and can't catch races.

## Database roles

From the skeleton onwards, the app never connects as the database owner.

| Role | Used by | Rights |
|---|---|---|
| `owner` | Migrations only (`php artisan migrate --database=owner`) | Owns the schema; DDL |
| `app` | The running app, queue workers, tests (the default connection) | `SELECT, INSERT, UPDATE, DELETE` on every table **except** the append-only ones in `config('database.append_only')` (`stock_movements`, `stock_reversals`, `audit_logs`), where it has `SELECT, INSERT` only. No DDL |

- `php artisan db:bootstrap` creates the database and both roles as the server superuser. It's for dev and CI only; in production, MySQL's first start creates the roles (`docker/prod/mysql-init.sh`, see [DEPLOY.md](../DEPLOY.md)).
- `App\Support\Database\DatabaseRoles` re-applies the app role's grants after every migration run (a `MigrationsEnded` listener), because `migrate:fresh` recreates tables. `php artisan db:grants` runs it by hand.
- Tests migrate as `owner` and run as `app`, so a missing grant fails in CI rather than in production. `AppRoleGrantsTest` proves on all four databases that the app role can't update or delete audit rows, or change the schema.

## Hosting

No paid host ([ADR 0007](adr/0007-codespaces-demo-no-paid-host.md)). The demo runs in Codespaces with seeded data. The production stack is proven by CI: `compose.prod.yaml` is built and booted on every PR, then `scripts/ci-production.sh` checks it from outside (HTTPS, headers, login) and inside (not root, no owner or root database credentials, append-only rules hold, redeploying keeps data). The smoke test also renders an invoice PDF through Gotenberg from a signed link, and drafts and submits a real order; the stock must still reconcile afterwards. Then Playwright signs in to the web client as each role against that stack.

One container serves both clients' needs from one origin, which Sanctum's same-site cookies require. `docker/prod/Caddyfile` sends Laravel's paths (`/api/*`, `/sanctum/*`, `/up`, `/docs/api`, `/problems/*`) to PHP, and serves the built web app for everything else, with `index.html` for the app's own routes.

## Security baseline

- Security headers on every response (`App\Http\Middleware\SecurityHeaders`, asserted in `ShellTest`): `nosniff`, frame denial, `Referrer-Policy: no-referrer`, COOP/CORP, a minimal `Permissions-Policy`, and a CSP of `default-src 'none'`. The one exception is the API reference page at `/docs/api`, which may load Stoplight Elements from unpkg. HSTS is sent over HTTPS in production. The web app's pages get their headers from Caddy instead: the same set, with a CSP that allows only its own origin and nothing inline (`script-src 'self'; style-src 'self'`, plus the hash of the one `<style>` element React Aria injects for touch handling), and `Referrer-Policy: same-origin`. A same-origin `GET` carries no `Origin` header, so Sanctum needs the `Referer` to recognise the web app; with `no-referrer`, every reload would sign the user out. `X-Powered-By` is turned off in both images (`expose_php`); middleware can't remove it, because PHP adds it afterwards.
- URLs are built from `APP_URL`, never from the request's `Host` header, which is client-controlled (and is `localhost` behind Codespaces' proxy).
- `/up` pings the database, so it fails when the database is unreachable.
- Login and token minting share one limit of 5 attempts a minute per email and IP.
- No secrets in the repo: `.env.example` only.
- Uploaded CSVs live on a private disk. Both they and PDFs are served through signed, expiring URLs; PDFs are made on request rather than stored.
