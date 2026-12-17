# Build plan

> Status: **accepted** (2026-11-28).

## How we work

- **Docs are the source of truth.** A change in design updates the docs in the same PR.
- **One slice = one branch + one PR**, squash-merged. Each slice has a definition of done below. Ideas that come up mid-slice go to the [backlog](#backlog), never into the slice.
- **Plan around review checkpoints, not weeks.** Slices are grouped into review batches, ordered by risk and dependency. A batch ends with a gate.
- **Every PR lists "decisions to check"**: design calls made inside the slice. Only choices that are costly to reverse are asked about up front.
- **Every gate ends with an automated demo and a release tag.** At the PoC gate the demo is the acceptance tests in CI on all four databases. From v1 it's a Playwright run per role.
- **Conventional-commit PR titles.** No AI attribution in commits or PRs. Past clients stay anonymous.

## Phase 0: Foundation

### Batch 0A: design (this PR)

| Slice | Scope | Done when |
|---|---|---|
| 0.1 Design docs | Everything in `docs/` | Docs accepted, and every decision below answered or accepted as written |

### Batch 0B: walking skeleton

| Slice | Scope | Done when |
|---|---|---|
| 0.2 Repo and scaffold ✓ | Laravel 13 in `api/`, `compose.yaml` (MySQL, Redis, Mailpit), Pest, Larastan, Pint, repo hygiene files (see checklist) | `make up && make test` passes on a fresh clone |
| 0.3 Four-database CI ✓ | GitHub Actions matrix (mysql, mariadb, pgsql, sqlsrv, sqlite unit), owner and `app` DB roles per dialect, Larastan and Pint jobs | All jobs green. A test proves `app` can't update an append-only table. `main` protected with these as required checks |
| 0.4 API shell ✓ | `/api/v1` routing, problem-details handler, cursor-pagination helper, security headers, Scramble at `/docs/api` with the committed spec and a drift check, `/up` health check | Error-shape, header and drift tests pass |
| 0.5 Auth and RBAC ✓ | Users, roles, `Permission` enum, `RolePermissions` with the doc-match test, Sanctum SPA login and device tokens, login rate limit, `audit_logs` writer | Doc-match tests for the permission matrix and transition table pass. Login works for each seeded role |
| 0.6 Production stack and Codespaces ✓ | `compose.prod.yaml`, CI boot and smoke test, `.devcontainer/`, `DEPLOY.md` stub | The prod stack boots in CI and the smoke test passes. Codespaces opens to a working API |

**Gate 0:** tag `v0.1.0`.

## Phase 1: PoC (the hard core, API and tests only)

### Batch 1A: ledger and schema

| Slice | Scope | Tests |
|---|---|---|
| 1.1 Full schema ✓ | Migrations for the rest of the [data model](DATA_MODEL.md) (`customers`, `users` and `audit_logs` exist since 0.5; `customers.price_list_id` is added here), CHECK constraints, `Money`, factories | One test per CHECK proves it fires on all four |
| 1.2 Ledger ✓ | `PostStockMovement`, receipts, adjustments, reversals, counts, `stock:reconcile` with both invariants | **7** (seeded random workload) |
| 1.3 Demo seeders ✓ | 300+ products, 40 customers, price lists. History is built through actions later, in 1.7 | Seed then reconcile is clean |

### Batch 1B: submit (the highest-risk batch)

| Slice | Scope | Tests |
|---|---|---|
| 1.4 Reservations under concurrency ✓ | `ReserveStock`, `ReleaseStock`, the naive version for comparison (the parallel-process harness exists since 1.2) | **1** (20 parallel requests for the last 5 units, naive vs real, recorded), **2** |
| 1.5 Pricing and credit ✓ | `PriceResolver` tiers, exposure query, customer lock | **3**, **4** |
| 1.6 Drafts and submit ✓ | `CreateDraftOrder`, `ReplaceDraftLines`, `SubmitOrder` with all four rules in one transaction; 409 lists every short line | Submit-path feature tests |

### Batch 1C: lifecycle and authorization

| Slice | Scope | Tests |
|---|---|---|
| 1.7a Fulfilment ✓ | Approve, reject, cancel, pick lists (claim, assign, pick, unpick), pack, unpack, ship | **5**, **6** |
| 1.7b Invoices and history ✓ | Invoice, mark paid, un-mark, void. Six-month order history seeded through the actions | Invoice races; seed then reconcile is clean |
| 1.8a Policies and scoping ✓ | Policies, customer global scope, sales-rep scope, 404 outside scope, the order list | **8**, plus an IDOR test that covers every endpoint with an id |
| 1.8b Catalog, stock and customer endpoints ✓ | Products (with each role's prices), price lists, stock levels, movements, receipts, counts, adjustments, reversals, customers with credit, holds | The IDOR test covers them; warehouse price hiding |

**PoC gate:** tests 1–8 green on all four databases. Tag `v0.5.0`. Stop and review before investing in the UI.

### Batch 1D: warehouses (after the PoC gate)

Agreed in the PoC review (2026-12-02): orders go to a chosen warehouse, and stock moves between warehouses. Filling one order from several warehouses stays after v1. API only, so it can run while the design system document is reviewed.

| Slice | Scope | Tests |
|---|---|---|
| 1.9 Choosing a warehouse ✓ | `customers.warehouse_id` (home warehouse), a rep can change a draft's warehouse, availability shown for the order's warehouse, `GET/POST/PUT /warehouses`, a second demo warehouse | **13** |
| 1.10 Transfers ✓ | `stock_transfers` and their lines, `transfer_out` and `transfer_in` movements, ship and receive with short receipts, cancel before shipping, `stock:reconcile` checks stock in transit | **14**, races: ship once, ship against a submit for the last units, receive once |

## Phase 2: v1 (portfolio-ready)

[Design system doc](DESIGN_SYSTEM.md) (tokens, light and dark, type, components, UX states) accepted **before** batch 2A starts.

| Batch | Slices |
|---|---|
| 2A Web shell | Three PRs. **2A.1 ✓** Vite app, design tokens, components, style-guide page, axe gate in Playwright (light and dark, desktop and phone), CI jobs `web` and `e2e`. **2A.2 ✓** Sign-in, layout and start page per role, density per role, 403, 404 and error pages; e2e signs in as each role. **2A.3 ✓** The production stack serves the built app from the API's origin, with its own CSP; e2e signs in as each role against it |
| 2B Customer and sales ✓ | Three PRs. **2B.1** Catalog with resolved prices, the cart as a server draft, submit with short-line fixes. **2B.2** Order list, details, cancel with a reason. **2B.3** Sales-manager approval queue with the customer's credit, approve and reject; customer holds |
| 2C Warehouse and admin ✓ | Six PRs. **2C.1 ✓** Pick lists: claim, scan, pack and ship. **2C.2 ✓** Stock, receiving, counts, and shipping and receiving transfers. **2C.3 ✓** Admin for products, price lists and warehouses. **2C.4 ✓** Stock corrections (adjust, reverse) and planning or cancelling transfers. **2C.5 ✓** Users, with their endpoints. **2C.6 ✓** Creating and editing customers, and assigning pick lists |
| 2D Back office ✓ | Five PRs. **2D.1 ✓** Invoice screens and PDFs (Gotenberg). **2D.2 ✓** Returns. **2D.3 ✓** Audit-log viewer, with an order's history. **2D.4 ✓** Low-stock alerts: a daily email digest, and the production queue worker that sends it. **2D.5 ✓** Queued CSV import with error report (**11**), and its screen |
| 2E Reports and warehouse API ✓ | Four PRs, each report with its screen. **2E.1 ✓** `ReportQueries` with one SQL file per dialect and the identical-results test; sales by customer and month, and AR aging. **2E.2 ✓** Low-stock (with what is in transit) and stale-pending reports. **2E.3 ✓** `report:ar-aging --plan` and `report:sales-by-customer --plan`, with the plans on 60,000 invoices and the sales index committed. **2E.4 ✓** Idempotency middleware on warehouse POSTs and its 7-day prune (**9**: `IdempotencyTest`, and the race in `LifecycleRaceTest`); test **10** already passes (`LifecycleTest`) |
| 2F Ship it | Three PRs. **2F.1 ✓** The customer flow (**12**) as one run through every role (`e2e/journey.spec.ts`), coverage for `Actions/` with a floor, and a CI workflow per database plus Larastan and Pint, each with its badge. **2F.2 ✓** README: the opening line, a marked spot for the demo video (recorded by hand), the architecture diagram, guarantees linked to their tests, non-goals and next steps at scale, Codespaces and the demo logins. **2F.3 ✓** ADRs accepted, `DEPLOY.md` checked against the production script (which found no way to create the first admin: `users:create-admin`), and the checklist ticked. What remains for the tag is the demo video |

**v1 gate:** the [portfolio checklist](#portfolio-ready-checklist) is complete. Tag `v1.0.0`.

**Afterwards:** the MAUI warehouse app, as a separate repo generating its client from `api/openapi.json`.

## Phase 3: for the warehouse app

Small changes the [MAUI warehouse app](https://github.com/bienthehuman/suki-app) needs, listed there as S1–S4. One PR each.

| Slice | Scope | Done when |
|---|---|---|
| 3.1 Device tokens last a shift ✓ (S1) | Tokens expire 12 hours after issue (`SANCTUM_EXPIRATION`), `expires_at` in the token response, expired tokens pruned daily (D32) | A token works at 11h59m of steady use and is refused at 12h01m |
| 3.2 Dropped-response switch ✓ (S3) | Test-only middleware that breaks the response after the request has run, in `local` and `demo` only | A pick through it is recorded once, the client sees a broken response, and a retry with the same key replays the answer |
| 3.3 Request IDs ✓ (S2) | `X-Request-Id` on every response, `instance` on 5xx problems, in the log context (D35) | Every response has a fresh ID, a 500's `instance` names it, and the log lines for the request carry it, the exception report included |
| 3.4 Scan source on picks ✓ (S4) | Optional `source` on the pick body (`camera`, `wedge`, `manual`), stored on the line and in the audit row (D34) | A pick without it is recorded as `camera`; each pick's source is in its audit row, the line's last in the response; an unknown source is a 422 |

## Acceptance tests

| # | Scenario | Pass condition | Stage |
|---|---|---|---|
| 1 | 20 parallel submits for the last 5 units | Exactly 5 units reserved; every other request gets 409; the CHECK never trips. The naive version is shown overselling | PoC |
| 2 | Two multi-line orders lock the same products in opposite line order | Both finish with no deadlock | PoC |
| 3 | Two orders submitted at once, each within credit but together over the limit | One `approved`, one `pending_approval` | PoC |
| 4 | Price list changes after an order is submitted | Order lines keep the old price | PoC |
| 5 | Invalid transition, e.g. ship a draft | 409; status unchanged | PoC |
| 6 | Cancel an approved order | Reservation released; available restored | PoC |
| 7 | Ledger invariant after a seeded random workload | `on_hand` equals the sum of movements for every product | PoC |
| 8 | Customer A requests customer B's order by ID | 404; no data leaks | PoC |
| 9 | Pick request replayed with the same Idempotency-Key | One pick recorded; same response returned | v1 |
| 10 | Wrong barcode scanned for a pick line | 422; nothing recorded | v1 |
| 11 | CSV import of 5,000 products with 20 bad rows | 4,980 imported; a downloadable error report lists the 20 rows | v1 |
| 12 | Customer flow: browse, order, submit, see status | Playwright end-to-end test passes | v1 |
| 13 | An order for a customer whose home warehouse is out of stock, while another warehouse has plenty | 409 listing the short lines; nothing reserved anywhere. Moved to the other warehouse, it submits and reserves only there | v1 (1.9) |
| 14 | A transfer shipped, then received short with a reason | Source loses the shipped quantity at shipping; destination gains what arrived; the difference is recorded as lost; `stock:reconcile` is clean before, during and after | v1 (1.10) |

## Decisions to check

Calls made in these docs. All accepted as written on 2026-11-28.

| # | Decision | Where | Why |
|---|---|---|---|
| D1 | The lifecycle states and transitions as drawn (no stored `submitted` status; `picking` starts on the first pick) | [LIFECYCLE.md](LIFECYCLE.md) | The original diagram wasn't available |
| D2 | `pending_approval` orders count toward credit exposure | LIFECYCLE, DATA_MODEL | Otherwise a customer can stack pending orders |
| D3 | Approving doesn't re-run the credit check | LIFECYCLE | The manager's approval *is* the override |
| D4 | A count may not bring `on_hand` below `reserved` (409); a manager resolves it | LIFECYCLE | Keeps the CHECK constraint true without silent un-reservation |
| D5 | Invoicing is an explicit sales-manager or admin action, not automatic on ship | LIFECYCLE, API | Shows the `shipped` exposure state; can become automatic later |
| D6 | Sales reps are scoped to customers where `sales_rep_id = me`; managers see all | RBAC | The plan didn't say. Gives the IDOR tests a second scope |
| D7 | Warehouse users self-claim pick lists; managers and admins can assign | RBAC, API | The plan has `assigned=me` but no role that assigns |
| D8 | Warehouse staff see no prices or totals | RBAC | Least privilege |
| D9 | Customers see their own available credit | RBAC | Useful in the cart. Easy to remove |
| D10 | Only `warehouse` users can mint device tokens | RBAC | The device token exists only for the warehouse app |
| D11 | `stock_levels` rows are created up front for every product × warehouse | DATA_MODEL | Avoids non-portable upserts on the hot path |
| D12 | `total = subtotal`, with no tax yet | DATA_MODEL | Tax isn't in the plan. The columns allow adding it |
| D13 | Gapless order and invoice numbers via a `number_sequences` table | DATA_MODEL | Portable, and invoice numbering is usually audited |
| D14 | Returns: warehouse records, sales manager approves; no credit notes | DATA_MODEL | Credit notes are accounting, a non-goal |
| D15 | `orders.version` optimistic lock on draft line edits | DATA_MODEL, API | Two users of one customer editing the same draft |
| D16 | Admins can't place, approve or pick orders | RBAC | Separation of duties |
| D17 | PHP 8.4 in Docker and CI (local CLI is 8.3) | ARCHITECTURE | Current, and supported by `pdo_sqlsrv` |
| D18 | No paid host; CI-booted prod stack plus Codespaces | ADR 0007 | Agreed at kickoff |
| D19 | Each customer has a home warehouse; new orders start there | DATA_MODEL | The simplest rule that makes a second warehouse useful |
| D20 | Reps, managers and admins can change a draft's warehouse; customer users can't | API, RBAC | Buyers shouldn't have to know the warehouses |
| D21 | Buyers see how many units are available in their order's warehouse | API | Lets them fix a short line before submitting. Easy to change to in stock / low / out |
| D22 | An open transfer reserves nothing; shipping checks what is available then | LIFECYCLE | Avoids a second kind of reservation. Shipping can fail with 409 if orders took the stock first |
| D23 | Once shipped, a transfer can't be cancelled. A wrong transfer is received and sent back | LIFECYCLE | Goods in a truck can't be un-shipped |
| D24 | Receiving less than was shipped needs a reason; the difference is recorded as lost. Receiving more is refused | DATA_MODEL | Keeps stock conserved and explained |
| D25 | Admins create and cancel transfers; the source warehouse ships; the destination receives | RBAC | There is no warehouse-manager role; staff act only on their own warehouse |
| D26 | Filling one order from several warehouses stays after v1 | Backlog | It needs partial shipments and reworks the order lifecycle |
| D27 | Interface face: Atkinson Hyperlegible Next, self-hosted; codes in the system monospace | DESIGN_SYSTEM | It tells apart `0/O` and `1/l/I`, which SKUs and document numbers depend on. Its `tnum` was confirmed in 2A.1, so no fallback is needed |
| D28 | Success badges share the accent's green | DESIGN_SYSTEM | Keeps the palette to one accent; every badge carries a word |
| D29 | Tailwind CSS v4 with its default theme cleared, so only Suki's tokens exist; lint fails on arbitrary values | DESIGN_SYSTEM, ARCHITECTURE | Enforces the design system rather than trusting it; themes switch variables, so no `dark:` variants; React Aria states map to variants through its plugin |
| D30 | React Aria Components for behaviour and accessibility, unstyled | DESIGN_SYSTEM, ARCHITECTURE | Keyboard and ARIA for tables, comboboxes, menus and dialogs without a visual style to fight |
| D31 | Tagline "Ordering and stock for wholesale suppliers" | DESIGN_SYSTEM | Says what it is in one line |
| D32 | Device tokens expire 12 hours after they're issued, not after 30 days without use | RBAC, API | A shift is the natural session for a handheld, and the warehouse app needs expiry to really happen (its decision W3). Accepted in [suki-app](https://github.com/bienthehuman/suki-app/blob/main/docs/BUILD_PLAN.md) on 2026-12-08 |
| D33 | A test-only switch that cuts off a response after the request has committed, live in `local` and `demo` (Codespaces) but inert elsewhere | API | Lets the warehouse app's retry be shown and tested against a real server on demand. `demo` is the Codespaces environment, which holds only seeded data |
| D34 | A pick's `source` defaults to `camera`; the line keeps only its last, the audit row every one | API, DATA_MODEL | The warehouse app's camera is its usual input, and older clients send nothing. Supervisors count hand-keyed labels from the audit log (its decision W19); the line shows how it was last scanned |
| D35 | Request IDs are UUIDv7s made by Suki, never taken from the client, and named in the body only on 5xx | API | The warehouse app shows the ID on a server error and sends it with its crash report, to find the log line. A client's ID can't be trusted to be unique, and a 4xx's detail already says what went wrong |

## Phase 0 baseline checklist

From the new-project playbook. Ticked as slices land.

**Repo and GitHub**
- [x] README (what it is, stack, run, test), `.gitignore`, `.gitattributes`, `.editorconfig`, `.env.example`, version pins (`.nvmrc`, `composer.json` platform) — 0.2. Badges land with CI in 0.3; `packageManager` with the web app in 2A
- [x] `main` protected: PRs required, squash only, force-push blocked, strict required checks matching the CI job names — 0.3
- [x] `.github/pull_request_template.md` (summary, test plan, decisions to check) — 0.2
- [x] CI on every PR: lint, static analysis, format check, unit, integration on four databases (0.3), OpenAPI drift (0.4). e2e joins from 2A
- [x] LICENSE, SECURITY.md, CONTRIBUTING.md, CLAUDE.md (environment quirks), Dependabot — 0.2

**Product shell** (from batch 2A)
- [x] SVG favicon, a title per route, app name and tagline, theme-color, 404 and error pages — 2A.1/2A.2
- [x] Design system accepted before screens — accepted 2026-12-02, before 2A
- [x] UX states on every screen: loading, empty, error, forbidden, confirm-destructive, toasts; sentence case; focus styles; show/hide on password fields — 2A onwards
- [x] axe gate (light and dark) and a keyboard pass from the first screens — 2A.1 (the keyboard pass is in `style-guide.spec.ts`)
- [x] Responsive: staff screens desktop-first; customer portal and warehouse screens work on phones too — e2e runs a desktop and a phone project

**Backend and data**
- [x] Health endpoint, API reference page, problem-details errors with codes, one list and pagination contract — 0.4
- [x] Auth, RBAC (permissions in code), append-only audit log, restricted DB role — 0.3/0.5
- [x] Security headers, rate limits on auth, secure cookies, no production secrets in the repo, demo users only in `local`/`demo` — 0.4/0.5
- [x] Docker Compose (DB, Redis, mail catcher), seeded demo data, one command for e2e on a fresh DB (`make e2e`, database `suki_e2e`) — 0.2/1.3/2B

**Delivery**
- [x] Deploy target chosen (ADR 0007), prod stack booted in CI, release tag per gate (from `v0.1.0`), demo logins in Codespaces — 0.6. Each codespace is private to its user and rebuilt from scratch, so a nightly reset isn't needed
- [x] Docs index, ADRs, conventions, this build plan with its backlog — 0.1

## Portfolio-ready checklist

- [x] "Open in Codespaces" button with a demo login for each role, listed in the README
- [x] Deployable but not hosted: `compose.prod.yaml`, deploy script, `DEPLOY.md`. Seeded data that looks real: 300+ products, 40 customers, six months of orders and invoices
- [ ] README opens with one sentence saying this mirrors private professional work, then a 3-minute video, the architecture diagram and a one-command setup — all but the video, which is recorded by hand before the tag
- [x] "Guarantees" section: no overselling, prices frozen at submit, credit enforced under concurrency, each linked to its test
- [x] ADRs 0001–0007 accepted
- [x] Report queries with execution-plan output and the index each one relies on
- [x] CI badges per database, Larastan and Pint; the tested database versions listed; coverage shown for `Actions/`
- [x] OpenAPI docs at `/docs/api`, with the spec committed
- [x] "What I'd do next at scale": multi-warehouse allocation, read replicas for reports, event-driven notifications
- [x] A non-goals section with one line each: payments, shipping carriers, multi-currency, accounting/GL, multi-tenant SaaS

## Backlog

Ideas that came up and don't belong in a current slice.

| Idea | Origin | Target |
|---|---|---|
| Per-IP login limit (today: per email and IP) | 0.5 | Before any public hosting |
| Trusted proxies, backups | 0.6 | Before any public hosting |
| ~~Queue worker in `compose.prod.yaml`~~ done | 0.6 | 2D.4, with the low-stock digest |
| Endpoints for receipts, counts, adjustments, reversals, products and warehouses | 1.2 (actions only) | done in 1.8b; creating warehouses stays an action |
| ~~Stop receiving inactive products~~ done | 1.2 | 1.8b |
| ~~Smoke test places an order~~ done | 0.6 (ARCHITECTURE) | 1.6 |
| Amend an approved order's lines (re-reserve the difference) | D4 resolution path | v1 (2B) |
| Credit exposure at submit, for the approver (today: only in the audit row) | 1.7a | v1 (2B), with the approval queue; the current exposure is on `GET /customers/{id}` |
| ~~The pick list index runs a query per list for its lines~~ done | 1.8a | 1.8b |
| ~~Endpoints for users, and for creating and editing customers~~ done | 1.8b | 2C.5 and 2C.6 |
| ~~Order status history beyond the timestamps on the order~~ done | 1.7a | 2D.3, `GET /orders/{id}/history` |
| ~~Stale-pending report: orders waiting for approval more than N hours~~ done | ADR 0002 | 2E.2, `GET /reports/stale-pending` |
| VAT line on orders and invoices | D12 | After v1 |
| Automatic invoicing on ship (config flag) | D5 | After v1 |
| Partial shipments and backorders, including one order filled from several warehouses | Lifecycle design, D26 | After v1 |
| MAUI warehouse app | Kickoff | Started 2026-12-08 in [suki-app](https://github.com/bienthehuman/suki-app); its API changes are phase 3 |
