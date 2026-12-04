# Order lifecycle

> Status: **accepted** (2026-11-28). The original plan's section 5 diagram was not available, so this is a reconstruction. Items marked **(decision)** are listed in [BUILD_PLAN.md › Decisions to check](BUILD_PLAN.md#decisions-to-check).

Every arrow below is one action class. The allowed moves live in a single transition table (`App\Domain\Orders\OrderTransitions`). Any move not in the table returns **409** and leaves the status unchanged (test 5). A test parses the table in this file and asserts it matches the code, so the doc can't drift.

## States

| Status | Meaning | Holds a reservation? | Counts toward credit exposure? |
|---|---|---|---|
| `draft` | Being built by a customer user or sales rep. Lines can be replaced. Prices are not final | No | No |
| `pending_approval` | Submitted, but over the credit limit or the customer is on hold. Waiting for a sales manager | **Yes** | **Yes** (decision) |
| `approved` | Accepted. Pick list created | Yes | Yes |
| `picking` | At least one pick recorded | Yes | Yes |
| `packed` | Every pick-list line fully picked | Yes | Yes |
| `shipped` | Left the warehouse. Shipment movements posted, reservation consumed | No (consumed) | Yes, until invoiced |
| `invoiced` | Invoice issued. Exposure now comes from the unpaid invoice | No | Via the invoice |
| `cancelled` | Terminal. Reservation released, pick list voided | No | No |
| `rejected` | Terminal. A sales manager declined a pending order. Reservation released | No | No |

`submitted` is not a stored status. Submitting moves a draft straight to `approved` or `pending_approval` in one transaction.

## Diagram

```mermaid
stateDiagram-v2
    [*] --> draft: CreateDraftOrder
    draft --> approved: SubmitOrder (within credit)
    draft --> pending_approval: SubmitOrder (over limit or on hold)
    pending_approval --> approved: ApproveOrder
    pending_approval --> rejected: RejectOrder
    approved --> picking: RecordPick (first pick)
    picking --> packed: PackOrder
    packed --> picking: UnpackOrder
    packed --> shipped: ShipOrder
    shipped --> invoiced: InvoiceOrder
    invoiced --> shipped: VoidInvoice
    draft --> cancelled: CancelOrder
    pending_approval --> cancelled: CancelOrder
    approved --> cancelled: CancelOrder
    picking --> cancelled: CancelOrder
    packed --> cancelled: CancelOrder
    rejected --> [*]
    cancelled --> [*]
```

## Transition table

<!-- transition-table:start -->
| From | To | Action | Who | Side effects |
|---|---|---|---|---|
| `draft` | `approved` | `SubmitOrder` | customer user, sales rep | Resolve prices, credit check, reserve stock, create pick list |
| `draft` | `pending_approval` | `SubmitOrder` | customer user, sales rep | Resolve prices, credit check, reserve stock |
| `pending_approval` | `approved` | `ApproveOrder` | sales manager | Record `approved_by`, create pick list |
| `pending_approval` | `rejected` | `RejectOrder` | sales manager | Release reservation, store reason |
| `approved` | `picking` | `RecordPick` | warehouse staff | Automatic on the first pick |
| `picking` | `packed` | `PackOrder` | warehouse staff | Requires every line `qty_picked = qty_to_pick` |
| `packed` | `picking` | `UnpackOrder` | warehouse staff | Correction path: reopen to fix a pick |
| `packed` | `shipped` | `ShipOrder` | warehouse staff | Post a `shipment` movement per line (on_hand −qty, reserved −qty) |
| `shipped` | `invoiced` | `InvoiceOrder` | sales manager, admin | Create invoice, due date = invoice date + `payment_terms_days` |
| `invoiced` | `shipped` | `VoidInvoice` | admin | Correction path: void the invoice (kept, marked void) so the order can be re-invoiced |
| `draft` | `cancelled` | `CancelOrder` | owner, sales manager, admin | None (nothing reserved) |
| `pending_approval` | `cancelled` | `CancelOrder` | owner, sales manager, admin | Release reservation |
| `approved` | `cancelled` | `CancelOrder` | owner, sales manager, admin | Release reservation, void pick list |
| `picking` | `cancelled` | `CancelOrder` | sales manager, admin | Release reservation, void pick list (picked goods go back to the shelf; no movement, since picking doesn't move stock) |
| `packed` | `cancelled` | `CancelOrder` | sales manager, admin | Same as `picking` |
<!-- transition-table:end -->

"Owner" means a customer user of the order's customer, or the sales rep assigned to that customer.

## Rules that span transitions

- **Lock order.** Every action that locks more than one row locks in this order: `customers` → `stock_levels` (by `product_id` ascending, then `warehouse_id`) → `orders` → `pick_lists` → `stock_transfers` → `order_returns`. This extends the sorted-locking rule in `ReserveStock` to the whole system (test 2).
- **Exposure changes under the customer lock.** Anything that raises a customer's exposure, or moves it between an order and an invoice (submit, invoice, void, un-mark paid), runs in a `CustomerTransaction`. Cancelling, rejecting and marking paid only lower it, so they don't need to.
- **One way to change a status.** `LockOrder` locks the stock rows (if stock will change) and then the order; `MoveOrder` checks the table above, writes and audits. Lines are read before the transaction, and the `version` proves they are still the lines.
- **A pick list is written under its order's row,** so claiming, picking, packing and cancelling can't overlap.
- **Only the assigned picker picks.** Claiming takes an unassigned list (409 `already-claimed` otherwise); a manager or admin can reassign it, until it is packed. Anyone in the warehouse may pack, unpack and ship.
- **Drafts are written under the customer lock too** (create, replace lines), so a draft can't change while it is being submitted. `SubmitOrder` reads the lines before its transaction, and the `version`, checked again under the lock, proves they are still the lines.
- **Order numbers come last.** `NextNumber` makes everyone else wait until the transaction ends, and goes before any plain read.
- **Read first, write last.** Once an action has written an order, line or pick list row, it reads those tables by primary key only. On SQL Server any other read can wait for rows that other orders' actions wrote, and two such actions deadlock. A test in `LifecycleTest` runs the actions and fails on any such read.
- **Check credit before writing.** Submit locks the customer, reserves, locks the order, quotes (`QuoteOrder`), checks credit, and only then writes the order (`PriceOrder`). On SQL Server the exposure sum waits for order rows other submits have written, whoever they belong to, so submits that write first deadlock. For the same reason, anything that inserts an order locks the customer first.
- **Release once.** Stock doesn't record whose reservation it is. An action that releases must hold the order's row and check its status first, with the stock rows locked before it (`LockStockLevels`, then the order, then `ReleaseStock`). Releasing twice would free another order's stock.
- **Reserve before plain reads.** Inside a transaction, reserve (or lock the stock rows) before the first plain `SELECT`. On MariaDB that read fixes a snapshot, and every order that commits in between costs a retry (see [DB_PORTABILITY.md](DB_PORTABILITY.md)).
- **Reservations follow the status.** A reservation exists exactly while an order is in `pending_approval`, `approved`, `picking` or `packed`. `stock:reconcile` checks this as a second invariant: `stock_levels.reserved` equals the sum of line quantities of orders in those statuses.
- **Approval doesn't re-run the credit check (decision).** Sending an order to a manager *is* the credit control. The manager sees the exposure figures at approval time and decides.
- **Shipped orders are never cancelled.** Goods that come back go through a return (see [DATA_MODEL.md › Correction paths](DATA_MODEL.md#correction-paths)).
- **Shortages found while picking.** If the shelf has less than the pick line needs, the picker records a stock count. A count may not bring `on_hand` below `reserved`. In that case the API returns 409 naming the orders that hold the reservation, and a sales manager resolves it by cancelling or amending one (amending an approved order is in the v1 backlog). (decision)

## Stock transfers

A transfer has its own short lifecycle. The allowed moves live in `App\Domain\Transfers\TransferTransitions`, and a test matches the table below against it. Any other move returns **409** `invalid-transition`.

```mermaid
stateDiagram-v2
    [*] --> open: CreateTransfer
    open --> in_transit: ShipTransfer
    open --> cancelled: CancelTransfer
    in_transit --> received: ReceiveTransfer
    received --> [*]
    cancelled --> [*]
```

<!-- transfer-table:start -->
| From | To | Action | Who | Side effects |
|---|---|---|---|---|
| — | `open` | `CreateTransfer` | admin | Lines and quantities. Reserves nothing (D22) |
| `open` | `in_transit` | `ShipTransfer` | warehouse staff of the source | A `transfer_out` movement per line; 409 `insufficient-stock` listing every short line if orders took the stock first |
| `open` | `cancelled` | `CancelTransfer` | admin | With a reason. Nothing moved |
| `in_transit` | `received` | `ReceiveTransfer` | warehouse staff of the destination | A `transfer_in` movement per line for what arrived. Less than shipped needs a reason and is recorded as lost (D24). More than shipped is refused |
<!-- transfer-table:end -->

- **Shipping locks the source's stock rows first**, like any other stock change, then the transfer; receiving does the same at the destination. Lines never change after creation, so they are read before the transaction.
- **Available means not reserved.** Shipping counts `on_hand - reserved` at the source, so an order's reservation is never shipped away.
- **Shipping and submitting compete for the same available stock.** Whichever locks first wins; the other gets 409. `TransferRaceTest` covers it, and shipping or receiving the same transfer twice at once.

