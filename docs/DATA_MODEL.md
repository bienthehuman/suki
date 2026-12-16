# Data model

> Status: **accepted** (2026-11-28). Changes from the original plan are marked **(new)**. Open choices are marked **(decision)**.

## Ground rules

1. **Money is integer centavos.** Every money column is `BIGINT` holding centavos, read and written through the `Money` value object. Floats never touch money. There is one currency, PHP, set in config; multi-currency is a non-goal.
2. **Stock is a ledger.** `stock_movements` is append-only, and `stock_levels` is a read model that changes only inside `PostStockMovement` (on_hand) or `ReserveStock`/`ReleaseStock` (reserved).
3. **Statuses are strings plus a CHECK**, not native enums, so the same migration runs on all four databases ([DB_PORTABILITY.md](DB_PORTABILITY.md)).
4. **JSON columns hold audit data only** and are never queried inside.
5. **SKUs and barcodes are normalised to upper case on write**, so lookups behave the same under every collation.
6. **Nothing is hard-deleted that history points at.** Products, customers, users and price lists are deactivated, not deleted.
7. **Append-only tables are enforced by the database.** The app's DB role has no `UPDATE` or `DELETE` on `stock_movements` or `audit_logs` (see [ARCHITECTURE.md › Database roles](ARCHITECTURE.md#database-roles)).

## Tables

| Table | Key columns | Constraints and notes |
|---|---|---|
| `customers` | id, code (unique), name, credit_limit, payment_terms_days, price_list_id (nullable), sales_rep_id (nullable) **(new)**, warehouse_id (nullable, home warehouse), is_on_hold, hold_reason, is_active | `credit_limit >= 0`, `payment_terms_days >= 0`. `sales_rep_id` is the rep who owns the account (decision). `warehouse_id` is where new orders go (D19) |
| `users` | id, name, email (unique), password, role, customer_id (nullable), warehouse_id (nullable), is_active, last_login_at | `role` CHECK in the five roles. CHECK: `customer_id IS NOT NULL` exactly when `role = 'customer'`, and `warehouse_id IS NOT NULL` exactly when `role = 'warehouse'` |
| `products` | id, sku (unique), barcode (unique), name, unit, base_price, reorder_point, is_active | `base_price >= 0`, `reorder_point >= 0`. SKU and barcode stored upper case. Barcode is required: SQL Server allows only one NULL in a unique column |
| `warehouses` | id, code (unique), name, is_active | Two seeded (`MAIN`, `SOUTH`). An inactive warehouse takes no new orders or transfers; work already there carries on. At least one stays active |
| `price_lists` | id, name (unique), is_active | |
| `price_list_items` | id, price_list_id, product_id, min_qty, unit_price | Unique `(price_list_id, product_id, min_qty)`. `min_qty >= 1`, `unit_price >= 0` |
| `stock_levels` | product_id, warehouse_id, on_hand, reserved | PK `(product_id, warehouse_id)`. `CHECK (on_hand >= 0 AND reserved >= 0 AND reserved <= on_hand)`. A row is created for every product × warehouse when either is created, so reservations and movements never need an upsert (decision) |
| `stock_movements` | id, product_id, warehouse_id, qty (signed), type, reason (nullable), reference_type, reference_id, reverses_movement_id (nullable) **(new)**, created_by, created_at | Append-only. `type` CHECK in `receipt, shipment, return, adjustment, count, transfer_out, transfer_in`. `qty <> 0`; receipts, returns and transfers in are positive, shipments and transfers out negative. Only an adjustment may reverse a movement. Index `(product_id, warehouse_id)`. "Reversed once" is enforced by `stock_reversals`. Writers lock `stock_levels`: the app role can't `SELECT ... FOR UPDATE` an append-only table |
| `stock_reversals` **(new)** | movement_id, reversal_id | Append-only. PK `movement_id`, unique `reversal_id`: a second reversal of a movement can't be stored |
| `orders` | id, number (unique), customer_id, warehouse_id, status, subtotal, total, placed_by, submitted_at, approved_by, approved_at, rejected_by, rejection_reason, cancelled_by, cancelled_at, cancellation_reason, shipped_at, created_at, updated_at, version | `status` CHECK in the lifecycle states. `subtotal >= 0`, `total >= 0`. `version` is an optimistic-lock counter for draft edits (decision) |
| `order_lines` | id, order_id, product_id, qty, unit_price, line_total | `qty > 0`. Unique `(order_id, product_id)`. Prices are null while the order is a draft and are copied in at submit (test 4). CHECK: both null, or both set with `line_total = unit_price * qty` |
| `pick_lists` | id, order_id (unique), warehouse_id, status, assigned_to (nullable), created_at, voided_at | `status` CHECK in `open, picked, voided`; `voided_at` is set exactly when voided |
| `pick_list_lines` | id, pick_list_id, order_line_id, qty_to_pick, qty_picked, picked_by, picked_at, pick_source | `qty_to_pick > 0`, `0 <= qty_picked <= qty_to_pick`, `pick_source` null or `camera`, `wedge`, `manual` (how the last pick was scanned; cleared by an unpick). Unique `order_line_id` |
| `stock_transfers` | id, number (unique), from_warehouse_id, to_warehouse_id, status, reason (nullable), created_by, shipped_by, shipped_at, received_by, received_at, cancelled_by, cancelled_at | `status` CHECK in `open, in_transit, received, cancelled`. `from_warehouse_id <> to_warehouse_id`. Numbers like `TR-2026-000012` |
| `stock_transfer_lines` | id, stock_transfer_id, product_id, qty, qty_received (nullable), lost_reason (nullable) | Unique `(stock_transfer_id, product_id)`. `qty > 0`. `qty_received` is null until received, then `0 <= qty_received <= qty`; a reason is required when it is less |
| `order_returns` **(new)** | id, number (unique), order_id, warehouse_id, status, reason, rejection_reason (nullable), recorded_by, decided_by, decided_at, timestamps | `status` CHECK in `pending, approved, rejected`. `decided_by` and `decided_at` are set exactly when it is no longer pending, and `rejection_reason` exactly when rejected. `warehouse_id` is the order's: the goods come back where they left. Numbers like `RET-2026-000003` |
| `order_return_lines` **(new)** | id, order_return_id, product_id, qty | Unique `(order_return_id, product_id)`. `qty > 0`. Per order and product, pending plus approved never exceed what shipped (checked in `RecordReturn` under the order's lock) |
| `invoices` | id, order_id, number (unique), amount, issued_at, due_date, paid_at (nullable), paid_recorded_by, voided_at (nullable) **(new)**, void_reason | At most one non-void invoice per order (enforced in `InvoiceOrder` under a lock, since partial unique indexes aren't portable). `paid_at` and `paid_recorded_by` go together, as do `voided_at` and `void_reason`. An invoice can't be both paid and void: un-mark it paid first |
| `number_sequences` **(new)** | name, period, next_value | PK `(name, period)`. Gapless order, invoice, transfer and return numbers (`SO-2026-000123`, `INV-2026-000045`, `TR-…`, `RET-…`), allocated by `NextNumber` under `lockForUpdate` inside the calling transaction. The year is Manila's. The `order`/`lock` and `invoice`/`lock` rows are what is locked, so starting a new year can't deadlock. The `catalog`/`lock` row is a mutex for creating products and warehouses, so neither misses the other's stock rows |
| `audit_logs` | id, actor_id, action, subject_type, subject_id, before JSON, after JSON, ip, user_agent, created_at | Append-only. Written by every action class |
| `idempotency_keys` | idempotency_key, user_id, method, path, request_hash, response_status, response_body JSON, created_at | PK `(user_id, idempotency_key)`. `response_status` is null while the first request runs. Pruned after 7 days by `idempotency:prune`. The only other delete removes a claim whose request ended in a 5xx or 429, so its retry can run |
| `import_runs` | id, type, file_path, original_name, status, total_rows, imported_rows, failed_rows, error_report_path, error, created_by, started_at, finished_at | Queued CSV import (test 11). `status` in pending, running, completed, failed. `imported_rows + failed_rows <= total_rows`. The upload and its error report live on the `imports` volume, shared by the app and the worker; `error` says why a failed run stopped |

Not listed: Laravel's own tables (`personal_access_tokens`, `sessions`, `jobs`, `failed_jobs`, `cache`).

### Invoices

An invoice's status is worked out, never stored: `void`, `paid`, `overdue` (the due date is before today) or `open`. "Today" and the due date are calendar days in Manila.

### Demo history

`DemoHistorySeeder` makes six months of orders with the real actions and the clock set back, in date order. Its rows in `number_sequences` (`demo_history`) hold the moment the story is told from and whether it finished, so an interrupted seed resumes and a finished one does nothing.

### Totals

`total = subtotal` for now: tax and discounts are out of scope. The two columns are kept so adding VAT later needs no migration on `orders` (decision).

### Prices

A line's unit price is the tier with the highest `min_qty` the quantity reaches on the customer's price list. If the list has no such tier, is inactive, or the customer has none, it is the product's `base_price`. The tier decides even when it is dearer than the base price: the list is what was agreed. `PriceOrder` copies prices into the lines at submit, and refuses any order that isn't a draft (test 4).

### Warehouses

- **Each customer has a home warehouse** (`customers.warehouse_id`). A new order starts there; a rep, manager or admin can move a draft to another active warehouse, which bumps its `version`. Stock is reserved and picked only in the order's warehouse.
- **While a customer has no home, or it is inactive,** new orders go to the first active warehouse (`HomeWarehouse`). The migration adds the column empty and fills it with the first warehouse, so it runs while the previous release is still serving; the column stays nullable until customers can be edited (2C).
- **A transfer moves stock in two steps.** Shipping posts a `transfer_out` movement (−qty) at the source for each line; receiving posts `transfer_in` (+qty received) at the destination. Between the two, the goods are *in transit*: in neither warehouse's `on_hand`, and recorded on the transfer.

### Credit exposure

```
exposure(customer) =
    sum(invoices.amount where paid_at is null and voided_at is null)
  + sum(orders.total where status in (pending_approval, approved, picking, packed, shipped))
```

`SubmitOrder` runs in a `CustomerTransaction`, which locks the customer row as its first statement, then computes exposure, so two simultaneous orders can't both see the old figure (test 3). The order is sent for approval if `exposure + this order > credit_limit` or `is_on_hold`.

## Invariants

Each one is tested in CI on all four databases and checked nightly by `stock:reconcile`:

1. `stock_levels.on_hand = sum(stock_movements.qty)` for every product × warehouse (test 7).
2. `stock_levels.reserved = sum(order_lines.qty)` over orders in reserving statuses, for every product × warehouse.
3. `reserved <= on_hand`, and both are non-negative (CHECK constraint; a test proves it fires).
4. Stock is conserved across warehouses: for every transfer line, −(its `transfer_out` movements) equals the shipped `qty`; once received, `qty_received` equals its `transfer_in` movements, and `qty - qty_received` is the quantity recorded as lost.

## Correction paths

Playbook rule: every write has a designed way to undo or correct it.

| Write | Correction | Who | How |
|---|---|---|---|
| Draft order lines | Replace lines, or cancel the draft | Owner | `PUT /orders/{id}/lines`, `POST /orders/{id}/cancel` |
| Submitted order | Cancel (before ship) | Owner until `approved`; sales manager until `packed` | Releases the reservation and voids the pick list |
| Approved order quantities | Amend lines (v1 backlog) | Sales manager | Re-reserves the difference under the same rules as submit |
| Pick recorded | Un-pick a line | Warehouse staff | `POST /pick-lists/{id}/lines/{line}/unpick`, allowed until packed |
| Pack | Unpack | Warehouse staff | `packed → picking` |
| Ship | Return | Warehouse staff records, sales manager approves or rejects (D14) | On approval, a `return` movement (+qty) per line, referencing the return. Credit notes are accounting, a non-goal |
| Return, approved | A stock count | Warehouse staff | Return movements aren't reversed: if the goods turn out unsellable, a count or adjustment takes them off the shelf |
| Return, pending | Reject it | Sales manager | Nothing moved; the units can be recorded again |
| Stock receipt | Reversal | Admin | Receipts, adjustments and counts only. Posts an `adjustment` movement with the opposite qty and `reverses_movement_id`. The original is never edited. A movement can be reversed once |
| Stock count | Another count, or a reversal | Warehouse staff, admin | Counts post differences, so a recount simply posts the new difference |
| Adjustment | Reversal | Admin | Same as receipt |
| Transfer, before shipping | Cancel | Admin | Nothing moved, so nothing to undo |
| Transfer, shipped | Receive it, then send it back | Warehouse staff | D23: shipped goods can't be un-shipped |
| Order's warehouse | Change it while the order is a draft | Rep, manager, admin | After submit, cancel and re-order |
| Invoice | Void | Admin | Sets `voided_at` and the reason, moves the order back to `shipped` |
| Invoice marked paid | Un-mark | Admin | Clears `paid_at`; the audit log keeps both events |
| Customer hold | Release hold | Sales manager | Toggle with a reason, audited |
| Price list item | Edit or remove | Admin | Doesn't affect submitted orders (prices are copied). The audit log keeps the old value |
| Product, customer, user | Deactivate or reactivate | Admin | `is_active`, never deleted |
| CSV import (v1) | None needed | Admin | Rows are upserts by SKU. A bad import is fixed by importing a corrected file |
