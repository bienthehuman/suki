# PoC review: v0.5.0

> Written 2026-12-02, at the PoC gate. The plan says to stop here and review before any UI work.

## Where it stands

- **Tag:** `v0.5.0` on `571f4d1`. CI passed all ten jobs on that commit: tests on MySQL, MariaDB, PostgreSQL and SQL Server, plus `unit`, `pint`, `larastan`, `openapi`, `production` and `fresh-setup`.
- **Acceptance tests 1 to 8** are green on all four databases. Tests 9 to 12 belong to v1.
- **Since `v0.1.0`:** 11 PRs (#12 to #22), 225 files changed.
- **API 0.7.0:** 51 operations on 46 paths. 61 action classes hold the business rules; controllers stay thin.
- **Tests:** 33 test files and about 45 race scenarios that run real parallel PHP processes. In CI each database job takes 2 to 3 minutes.

## What the PoC proves

| Claim | Evidence |
|---|---|
| No overselling | T1: 20 parallel HTTP submits for the last 5 units give five 200s and fifteen 409s on all four databases. The naive version sells all 20 (ADR 0003 records the measured results) |
| No deadlocks between multi-line orders | T2 runs with one attempt, so a deadlock fails the test instead of being retried |
| Credit enforced under concurrency | T3 fails on all four databases when the customer lock is removed |
| Prices frozen at submit | T4 changes the price list, base price and the customer's list afterwards |
| Only allowed status changes | T5 tries every action from every status that doesn't allow it; each refusal changes nothing |
| Cancelling releases stock | T6, plus every cancel and ship race leaving stock reconciled |
| The ledger explains stock | T7, and `stock:reconcile` after every race test and seed |
| No cross-customer leaks | T8, and `ScopeTest`, which finds every endpoint with an id by itself (29 today) and tries each as another company's buyer, another rep and another warehouse's picker |
| Warehouse staff never see money | A test reads every endpoint a picker can read and looks for prices or amounts |
| It deploys | The production stack boots in CI, takes an order, reconciles, and refuses privileged database statements |
| Upgrades work | `v0.1.0` seeded, then upgraded to this release and reseeded, with no pending migrations and stock reconciling |

The demo has 320 products, 40 customers and six months of orders and invoices, all made by the real actions. Every order status and every invoice status is represented.

## What went wrong, and how it was caught

Problems in merged code:

1. **SQL Server deadlock on submit (#17, fixed in #18).** Submit wrote an order's lines and then read them again. On SQL Server that read can wait on another order's new lines, so two submits could deadlock; when the retries ran out the user got a 500. Stock and credit stayed correct. My 1.6 report called the races clean because retries hid it. A test now fails on any read of order tables after a write, on every database, without depending on timing.
2. **CI checks racing their own pipe (since #8 and #13, fixed in #22).** Two production checks used `cmd | grep -q` under `pipefail`. One failed only now and then. The other, negated, could have passed even if the app held root database credentials. A fake credential planted for one run now fails it.

Caught before merging:

- **T3 proved nothing on two databases at first.** Every order bought the same product, so the stock row's lock hid a missing customer lock.
- **Customers deadlocked on SQL Server's credit check.** Submit now quotes and checks credit before writing.
- **MariaDB 11.6+ refuses stale writes.** That changes how the naive version fails, so both versions are recorded.
- **The demo history gave every order to 3 customers,** because of a modulus that shared a factor with 39.
- **The customer scope made three older tests pass for nothing.** They now read the tables directly.

How tests were checked: deliberate breaks of the code, about 275 across slices 1.4 to 1.8b. Every survivor got a test or was explained in its PR. Lock breaks were also run on all four databases, because the databases disagree.

My own misses:
- A timed-out mutation run once left a break in `CancelOrder`. I restored it from a backup and compared the code before continuing.
- For the PoC tag I first told you there were six ADRs; there are seven.

## Decisions worth a second look

| Decision | Why it was made | Cost |
|---|---|---|
| SQL Server keeps plain READ COMMITTED; deadlocks are avoided by step order (lock, read, decide, write) | Works on any database setting | New actions must follow the rule. A test enforces it for order actions only |
| Submit requires the draft's `version` | Nobody submits lines they haven't seen | Not in the original plan; the web client must send it |
| Reaching the credit limit exactly is approved; a dearer tier still wins | The list is what was agreed | Can look odd in the UI |
| One warehouse: orders go to the first active one | Choosing one isn't designed | Multi-warehouse needs design before v1 if it matters |
| The history seeder runs on every fresh setup | The demo should look lived-in | Seeding takes 31 to 58 seconds, which Codespaces pays |
| Users, and creating or editing customers, have no endpoints yet | They come with their screens in 2C | The admin UI depends on 2C |

## Before UI work

- **Required by the plan:** a design system document (tokens, light and dark, type, components, UX states), accepted before batch 2A.
- **API gaps the screens will need:** the credit exposure at submit for the approver (2B), status history beyond timestamps (2D), user management (2C).
- **Not needed until something is publicly hosted:** a per-IP login limit, trusted proxies and backups.
- **Developer experience:** the full suite takes about 14 minutes locally on MySQL when all four databases run at once, against 3 minutes in CI. Running one database at a time is faster.

## Questions for you

1. Is the API shape right for the web client, especially `version` on submit and the prices each role sees?
2. Keep plain READ COMMITTED on SQL Server, or turn on READ COMMITTED SNAPSHOT as well?
3. Does multi-warehouse matter for v1?
4. Require `fresh-setup` on `main`, and delete the merged local branches?
5. Ready to start the design system document?
