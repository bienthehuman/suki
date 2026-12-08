# Roles and permissions

> Status: **accepted** (2026-11-28). Items marked **(decision)** are in [BUILD_PLAN.md › Decisions to check](BUILD_PLAN.md#decisions-to-check).

## Model

- **Permissions are in code** (`App\Auth\Permission`, a string-backed enum). **Roles are a fixed set** stored on `users.role`. The role → permission map below is the source of truth: a test parses the table between the markers and asserts it equals the map in `App\Auth\RolePermissions`.
- **Policies** (`App\Policies`) say what a role may do to a record it can see. **Access classes** (`OrderAccess`, `PickListAccess`, `InvoiceAccess`, `CustomerAccess`, `StockAccess`, `ProductAccess`, `TransferAccess`, `ReturnAccess`) say which records those are, then ask the policy. Actions call them, so no caller can skip the check; list endpoints call `Gate::authorize('viewAny', ...)`.
- **`OwnCompany`** is the safety net: while a customer user is logged in, every Eloquent query on orders, invoices and customers is limited to their company, even one that forgot the access classes. Query-builder queries (`DB::table`) aren't covered.
- **Scope before permission.** Records outside a user's scope return **404**, not 403, so IDs can't be probed (test 8). A permission failure on a record inside scope returns 403. `ScopeTest` finds every route with an id by itself and tries it as each kind of outsider: a new endpoint is tested without anyone remembering to.

## Roles

| Role | Who | Scope |
|---|---|---|
| `admin` | Runs the system: catalog, price lists, users, stock corrections | Everything |
| `sales_manager` | Approves credit exceptions, manages holds, invoices | All customers |
| `sales_rep` | Places and follows orders for their accounts | Customers where `customers.sales_rep_id = me` (decision) |
| `warehouse` | Receives, picks, packs, ships, counts | Pick lists and stock in their warehouse. Sees order lines and quantities, **no prices or totals** |
| `customer` | A buyer at a customer company | Their own `customer_id`, enforced by a global query scope. Every user of the same customer sees all of that customer's orders |

## Permission matrix

<!-- permission-matrix:start -->
| Permission | admin | sales_manager | sales_rep | warehouse | customer |
|---|---|---|---|---|---|
| `catalog.view` | ✓ | ✓ | ✓ | ✓ | ✓ |
| `catalog.manage` | ✓ | | | | |
| `price_lists.manage` | ✓ | | | | |
| `customers.view` | ✓ | ✓ | ✓ | | |
| `customers.manage` | ✓ | | | | |
| `customers.hold` | ✓ | ✓ | | | |
| `orders.view` | ✓ | ✓ | ✓ | | ✓ |
| `orders.create` | | | ✓ | | ✓ |
| `orders.submit` | | | ✓ | | ✓ |
| `orders.set_warehouse` | ✓ | ✓ | ✓ | | |
| `orders.cancel_own` | | | ✓ | | ✓ |
| `orders.cancel_any` | ✓ | ✓ | | | |
| `orders.approve` | | ✓ | | | |
| `orders.invoice` | ✓ | ✓ | | | |
| `pick_lists.work` | | | | ✓ | |
| `pick_lists.assign` | ✓ | ✓ | | | |
| `orders.pack_ship` | | | | ✓ | |
| `stock.view` | ✓ | ✓ | ✓ | ✓ | |
| `stock.receive` | | | | ✓ | |
| `stock.count` | | | | ✓ | |
| `stock.adjust` | ✓ | | | | |
| `transfers.manage` | ✓ | | | | |
| `transfers.ship` | | | | ✓ | |
| `returns.record` | | | | ✓ | |
| `returns.approve` | | ✓ | | | |
| `invoices.view` | ✓ | ✓ | ✓ | | ✓ |
| `invoices.mark_paid` | ✓ | ✓ | | | |
| `invoices.unmark_paid` | ✓ | | | | |
| `invoices.void` | ✓ | | | | |
| `reports.view` | ✓ | ✓ | | | |
| `imports.run` | ✓ | | | | |
| `users.manage` | ✓ | | | | |
| `audit.view` | ✓ | | | | |
| `devices.token` | | | | ✓ | |
<!-- permission-matrix:end -->

Admins deliberately can't place, approve or pick orders: separation of duties keeps the demo honest. `orders.approve` is held by sales managers only, as the plan requires.

### Transfers (D25)

- `transfers.manage` (admin): create and cancel transfers, and see all of them.
- `transfers.ship` (warehouse): ship a transfer out of your own warehouse.
- Receiving uses `stock.receive`, for transfers into your own warehouse.
- Warehouse staff see the transfers leaving or arriving at their warehouse; managers, reps and customers see none.

### Returns (D14)

- `returns.record` (warehouse): record goods that came back from a shipped order of your own warehouse. Warehouse staff don't see orders, so they find it by number.
- `returns.approve` (sales manager): approve a return, which puts the goods back on the shelf, or reject it with a reason.
- Warehouse staff see their warehouse's returns, sales managers all of them; admins, reps and customers see none.

### Audit log and order history

- `audit.view` (admin): the raw audit log, with every row's before and after, IP and user agent.
- An order's history follows the order's own scope: whoever can see the order sees what happened to it, curated from the audit log. Customers see staff by role, not by name, and nothing about picking or returns. Return events are shown only to those who handle returns (sales managers) and to admins.

### Reports

- `reports.view` (admin, sales manager): sales by customer and month, receivables aging, low stock and orders waiting for approval, across every customer and warehouse. Reps, warehouse staff and customers get 403, before any filter is read.

### Low-stock digest

- Each morning at 7:00 (Manila), active admins get an email of everything below its reorder point in every active warehouse, and active warehouse staff get their own warehouse's part. Sales roles and customers get none.
- The email lists stock and reorder points, never prices. Nobody is emailed when nothing is low.

## Roles × main-flow steps

Playbook rule: walk every role through every step during design. ✓ = does it, 👁 = can see it, — = no access (404 for scoped records).

| Step | admin | sales_manager | sales_rep | warehouse | customer |
|---|---|---|---|---|---|
| Browse catalog | ✓ base price | ✓ base price | ✓ sees the customer's resolved price when ordering for them | ✓ no prices | ✓ own resolved price and tiers |
| Create and edit draft | — | — | ✓ for assigned customers | — | ✓ |
| Submit | — | — | ✓ | — | ✓ |
| Move a draft to another warehouse (D20) | ✓ | ✓ | ✓ for assigned customers | — | — |
| See credit exposure | 👁 | 👁 | 👁 own accounts | — | 👁 own available credit (decision) |
| Approve or reject pending | 👁 | ✓ | 👁 | — | 👁 status only |
| Assign pick list | ✓ | ✓ | — | ✓ claims an open one for themselves (decision) | — |
| Pick, unpick | — | — | — | ✓ | — |
| Pack, unpack, ship | — | — | — | ✓ | — |
| Cancel before picking starts (draft, pending, approved) | ✓ | ✓ | ✓ | — | ✓ |
| Cancel while picking or packed | ✓ | ✓ | — | — | — |
| Invoice | ✓ | ✓ | — | — | — |
| Mark invoice paid | ✓ | ✓ | — | — | — |
| Void invoice | ✓ | — | — | — | — |
| Receive stock | — | — | — | ✓ | — |
| Cycle count | — | — | — | ✓ | — |
| Adjust or reverse stock | ✓ | — | — | — | — |
| Plan or cancel a transfer | ✓ | — | — | — | — |
| Ship or receive a transfer | — | — | — | ✓ own warehouse | — |
| Record return | — | — | — | ✓ | — |
| Approve return | — | ✓ | — | — | — |
| Put customer on hold | ✓ | ✓ | — | — | — |
| Reports | ✓ | ✓ | — | — | — |
| CSV import | ✓ | — | — | — | — |
| View audit log | ✓ | — | — | — | — |

## Authentication

| Client | Mechanism | Notes |
|---|---|---|
| React web app | Sanctum SPA cookie auth on the same site | CSRF via `/sanctum/csrf-cookie`. Secure, HttpOnly, SameSite=Lax cookies |
| Warehouse app | Sanctum personal access token, one per device | `POST /auth/tokens` with `device_name`. Only `warehouse` users can mint tokens (decision). Tokens expire 12 hours after they're issued, one shift, however much they're used (D32). `SANCTUM_EXPIRATION` sets it in minutes; expired tokens are deleted a day later |

- Login and token minting share a limit of 5 attempts per minute per email and IP.
- A wrong password, an unknown email and an inactive account give the same answer, and an unknown email still costs a hash, so accounts can't be enumerated.
- Each device has one token: logging in again with the same `device_name` replaces it.
- Inactive users and users of inactive customers can't log in, and their sessions and tokens are revoked on deactivation. `EnsureActiveUser` also checks on every request.
- Demo logins are seeded only when `APP_ENV` is `local` or `demo`, with the password in `DEMO_PASSWORD`.
