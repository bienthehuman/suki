# API changelog

Every change to the published contract (`api/openapi.json`) gets an entry here. CI fails a PR that changes the spec without one (`scripts/check-openapi.sh`). The version is `info.version` in `api/config/scramble.php`.

Until v1 ships, minor versions may break. After that, `/api/v1` only grows.

## 0.25.0 (2026-12-17)

- Every response carries an `X-Request-Id` header, a UUID made for that request and written on its log lines. Server errors (5xx) also name it in the problem body as `instance` (`urn:uuid:<id>`) (D35).

## 0.24.0 (2026-12-16)

- `POST /pick-lists/{id}/lines/{line}/pick` takes an optional `source`: `camera` (the default), `wedge` or `manual`. Pick list lines answer `pick_source`, how the last pick was scanned, or null (D34).

## 0.23.0 (2026-12-08)

- `POST /auth/tokens` also answers `expires_at`. Device tokens now expire 12 hours after they're issued (one shift), however much they're used, instead of after 30 days without use (D32).

## 0.22.0 (2026-12-05)

- Warehouse POSTs (pick-list claim, pick and unpick; order pack, unpack, ship and returns; transfer ship and receive; stock receipts and counts) require an `Idempotency-Key` header (a UUID). A retry with the same key replays the first response with `Idempotent-Replayed: true`.
- New problem type `idempotency-key-in-use` (409): a request with the same key was still running.

## 0.21.0 (2026-12-05)

- Reports (admins, sales managers): `GET /reports/low-stock?warehouse_id=` (what is below its reorder point, with what transfers in transit bring) and `GET /reports/stale-pending?hours=` (orders waiting for approval at least that long).

## 0.20.0 (2026-12-05)

- Reports (admins, sales managers): `GET /reports/sales-by-customer?from=&to=` (invoiced sales per customer and Manila month) and `GET /reports/ar-aging` (what each customer owes, by days past due).

## 0.19.0 (2026-12-05)

- CSV product import (test 11), for admins: `POST /imports/products` queues it; `GET /imports` and `GET /imports/{id}` follow it; `GET /imports/{id}/errors` downloads the skipped rows.

## 0.18.0 (2026-12-05)

- `GET /orders/{id}/history`: an order's story from the audit log, for anyone who can see the order.
- `GET /audit-logs` (admins): the raw audit log, filtered by record, actor or action.

## 0.17.0 (2026-12-04)

- Returns (D14): `POST /orders/{id}/returns` (warehouse staff) records goods that came back; `GET /returns`, `GET /returns/{id}`, and `POST /returns/{id}/approve` and `/reject` (sales managers). Approving posts `return` movements; nothing else changes.
- `GET /returns/returnable?order_number=` (warehouse staff): a shipped order of their warehouse with what can still come back.

## 0.16.0 (2026-12-04)

- `GET /invoices/{id}/pdf` returns a signed link, valid for 5 minutes, to `GET /invoices/{id}/pdf/file`, which streams the invoice as a PDF with no login.
- `InvoiceResource` gains `customer_name`.
- `OrderResource` gains `invoice` (`{id, number}`): the invoice that stands on an invoiced order, else null.
- `service-unavailable` (503) also means a service the request needs is down: the PDF renderer.

## 0.15.0 (2026-12-04)

- `POST /customers` and `PUT /customers/{id}` (admins): add and change customers. Adding is refused with 403 before the body is validated.
- `GET /pick-lists/{id}/pickers` (managers, admins): who a list can be assigned to.
- `PickListResource` gains `assignee_name`.

## 0.14.0 (2026-12-04)

- `GET /users`, `POST /users` and `PUT /users/{id}` (admins): list, add and change accounts, with `AccountResource`. Non-admins get 403 before the body is validated.

## 0.13.0 (2026-12-04)

- `GET /stock-levels` takes `product_id`: one product's stock in each warehouse, for its history page.

## 0.12.0 (2026-12-04)

- `PriceListItemResource` gains `sku` and `name`, so a price list's tiers say which product they price.

## 0.11.0 (2026-12-04)

- `UserResource` (`GET /me`, sign-in) gains `warehouse_id`, so the web app offers Ship and Receive only to the warehouse whose turn it is.

## 0.10.0 (2026-12-04)

- `OrderResource` gains `customer_name`, as the order list already has, so a buyer's order page can name the customer.
- An order's `subtotal` and `total` are null until it is submitted, not only while it is a draft: a draft cancelled before submit was never priced, and showed `0.00`.

## 0.9.0 (2026-12-02)

- `GET /transfers`, `GET /transfers/{id}`, `POST /transfers`, `POST /transfers/{id}/ship`, `/receive`, `/cancel`.
- New permissions `transfers.manage` and `transfers.ship` in `GET /me`.
- Stock movements can be `transfer_out` and `transfer_in`.

## 0.8.0 (2026-12-02)

- `GET /warehouses`, `POST /warehouses`, `PUT /warehouses/{id}`.
- `PUT /orders/{id}/warehouse`: move a draft to another warehouse.
- `OrderResource` and `CustomerResource` gain `warehouse_id`.
- `ProductResource` gains `available`; `GET /products` takes `warehouse_id`.
- New permission `orders.set_warehouse` in `GET /me`.

## 0.7.0 (2026-12-02)

- Catalog: `GET/POST /products`, `GET /products/by-barcode/{code}`, `PUT /products/{id}`, and price lists with their items.
- Stock: `GET /stock-levels`, `GET /stock-movements`, `POST /stock-receipts`, `/stock-counts`, `/stock-adjustments`, `/stock-movements/{id}/reverse`.
- Customers: `GET /customers`, `GET /customers/{id}`, `POST /customers/{id}/hold`, `/release-hold`, `GET /me/credit`.

## 0.6.0 (2026-12-01)

- `GET /orders`: the order list, filtered by `status` and `customer_id`.

## 0.5.0 (2026-12-01)

- `POST /orders/{id}/invoice`, `GET /invoices`, `GET /invoices/{id}`, `POST /invoices/{id}/mark-paid`, `/unmark-paid`, `/void`.

## 0.4.0 (2026-12-01)

- `POST /orders/{id}/approve`, `/reject`, `/cancel`, `/pack`, `/unpack`, `/ship`.
- `GET /pick-lists`, `GET /pick-lists/{id}`, `POST /pick-lists/{id}/claim`, `/assign`, `/lines/{line}/pick`, `/lines/{line}/unpick`.
- `OrderResource` gains `approved_at`, `shipped_at`, `cancelled_at`, `rejection_reason` and `cancellation_reason`.
- New problem type `already-claimed` (409).

## 0.3.0 (2026-12-01)

- `POST /orders`, `GET /orders/{id}`, `PUT /orders/{id}/lines`, `POST /orders/{id}/submit`.
- Every 409 is documented as one `Problem.conflict` response. An endpoint can answer several kinds of conflict; the `type` says which.

## 0.2.1 (2026-11-30)

- `UserResource.permissions` is documented as a list of `Permission`. It was a set of fixed-length tuples, one per role. Responses are unchanged.

## 0.2.0 (2026-11-29)

- `POST /auth/login`, `POST /auth/logout`, `GET /me` (cookie sessions for the web app).
- `POST /auth/tokens`, `DELETE /auth/tokens/current` (device tokens, warehouse users only).
- 400 and 429 responses are documented as problems, like every other error.

## 0.1.0 (2026-11-29)

- `GET /api/v1`: API name, version and reference link.
- One error shape for every endpoint: `application/problem+json` with `{type, title, status, detail, errors}`.
- Cursor pagination contract for lists: `?cursor=&limit=` → `{data, meta: {next_cursor, prev_cursor, limit}}`.
