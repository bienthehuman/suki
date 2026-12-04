# Suki: notes for coding agents

Read [docs/README.md](docs/README.md) first. The docs are the source of truth; update them in the same PR when the design changes.

## Environment quirks

- **Run PHP only in the container.** The host CLI is PHP 8.3, but the project needs 8.4 (Pest 5 and Symfony 8 require it). Use `make` targets, or `docker compose exec -T app <cmd>` with the stack up, or `docker compose run --rm --no-deps -T app <cmd>` with it down.
- **`composer.json` pins `config.platform.php` to 8.4.28.** Symfony 8 needs at least 8.4.1, so don't lower it to `8.4.0`.
- **Ports:** API 8280, web client 8281, Mailpit 8225, MySQL 13306, all bound to 127.0.0.1. Other local projects use 8000 and 8025.
- **Run Node only in the `web` container** (`make web-check`, `make e2e`, or `docker compose --profile web run --rm --no-deps -T web <cmd>`). Its image pins pnpm and Playwright's Chromium; bump `PLAYWRIGHT_VERSION` in `docker/web/Dockerfile` with `@playwright/test`. The whole repo is mounted at `/repo`, so the web tests can read `docs/`.
- **e2e signs in once per role** (`e2e/auth.setup.ts`) and reuses the session: the API allows 5 sign-ins a minute per email. A test that must sign in uses its own demo user (`sales_rep2`, `sales_rep3`). `make e2e` clears e2e's cache first, so the limit counts from zero.
- **e2e has its own database.** `make e2e` rebuilds and seeds `suki_e2e` and runs it behind the `api-e2e` service (profile `e2e`; Redis databases 2 and 3), so tests may create and change data freely. It needs only `make up` (image, vendor, `.env`). Keep `--no-reload` on that service's `artisan serve`: with reloading, the server drops `DB_DATABASE` and falls back to `suki` from `.env`. Specs are written against the full demo seed (e.g. south stock of `RICE-101`), so don't shorten it for speed. Playwright runs **2 workers** and `api-e2e` serves 4 requests at once (`PHP_CLI_SERVER_WORKERS`): with a browser per core, axe and the API starved each other and tests timed out for no reason in the code.
- **Design tokens** live in `web/src/styles/theme.css` and must match the tables in `docs/DESIGN_SYSTEM.md` (a test compares them, and the contrast pairs). Tailwind's defaults are cleared, and lint rejects arbitrary values like `p-[13px]`: add a token instead.
- **Tests:** `make test DB=<mysql|mariadb|pgsql|sqlsrv>` is what CI runs. Feature tests use database `suki_test`, migrate as `owner` (`Tests\Concerns\RefreshDatabaseAsOwner`) and run as the restricted app role. Unit tests don't touch a database.
- **Two DB roles.** Migrations must use `--database=owner` (`make migrate`, `make fresh`). The default connection is the app role, which has no DDL rights. Grants are re-applied after each migration run by a `MigrationsEnded` listener. During migrations Laravel swaps `database.default` to `owner`, so code that needs the app connection reads `config('database.app_connection')`.
- **New append-only table?** Add it to `config/database.php` `append_only`.
- **Image user ids** come from `HOST_UID`/`HOST_GID` (the Makefile exports them from `id -u`/`id -g`). Bash treats `UID` as read-only, so don't use that name.
- **Larastan** analyses `app`, `config`, `database`, `routes` and `bootstrap`. Pest test files are excluded, because PHPStan can't see the rebound `$this` in Pest closures.
- **The container mounts the whole repo** at `/var/www` (working dir `/var/www/api`), so tests can read `docs/`.
- **Changed the API?** Run `make openapi`, commit `api/openapi.json`, and add an entry to `docs/API_CHANGELOG.md`; the `openapi` CI job checks both.
- **`make openapi` needs a database:** Scramble reads columns for model-backed resources. It rebuilds its own MySQL database, `suki_openapi`, every run.
- **Production stack:** `scripts/ci-production.sh` boots it in its own compose project on ports 28080/28443 and removes only that. Header checks belong in `scripts/smoke.sh`: in-process tests can't see what PHP or Caddy adds.
- **Every service in `compose.prod.yaml` needs a health check.** CI's Compose fails `up --wait` on one without; newer versions don't, so it passes locally.
- **`make up` on an empty volume** must create the DB roles before the app starts (its health check uses the app role). The `fresh-setup` CI job covers it; your own volume will hide a break.
- **New CHECK?** Name it `<table>_<rule>_check` and add it to `checkViolations()` in `SchemaTest`; a test compares that list with the database.
- **Migrations must work on a seeded database from the last tag,** with the previous release still running.
- **Race tests:** add a scenario to `tests/Concurrency/Scenarios.php` and run it through `Parallel::run()`. Break the lock once to see the test fail. Run them on all four databases; they disagree.
- **Only `PostStockMovement` writes movements and `on_hand`; only `ReserveStock` and `ReleaseStock` change `reserved`** (shipping aside, `StockWritersTest`). Lock with `LockStockLevels` before deciding anything.
- **Credit decisions** go through `CustomerTransaction`, never a hand-written `lockForUpdate()` on the customer.
- **A race test must fail without its lock on all four databases.** Give rivals separate rows everywhere else, or another lock hides the missing one.
- **Read first, write last** in actions (docs/LIFECYCLE.md). Add new order actions to the `reads before it writes` test in `LifecycleTest`.
- **Scope in tests:** while a customer user is logged in, Eloquent sees only their company. Assert about other companies' rows with `DB::table`, or the test passes for nothing.
- **New endpoint with an id?** `ScopeTest` will try it; add its record to `company()`.
- **Seeders** run in the production image: no Faker, no dev packages. They add what's missing and run as the app role (never `--database=owner`).
- **Errors:** throw a `ProblemException` subclass (it names its `ProblemType`) for business-rule failures. Adding a `ProblemType` case means adding its row to the `problem-types` table in `docs/API.md`. `ProblemRenderer` runs *before* Laravel converts framework exceptions, so new framework exception kinds may need mapping there.
- **Auth in tests:** cookie login needs an `Origin` listed in `sanctum.stateful`. Guards cache the user between requests in one test, so call `app('auth')->forgetGuards()`. CSRF checks are skipped unless the environment is changed from `testing`.
- Use `--compact` (or `make test`) for test output, to keep logs short.

## Rules

- Business rules live in action classes (`api/app/Actions`); controllers stay thin. See docs/ARCHITECTURE.md.
- Never add AI attribution to commits or PRs. Past clients are never named.
- One slice per branch and PR, with "decisions to check" in the PR body.
