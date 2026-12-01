# ADR 0003: Conditional UPDATE for reservations, not SELECT ... FOR UPDATE

- Status: accepted
- Date: 2026-11-28

## Context

There are two common ways to stop two orders reserving the same last units:
- **Pessimistic:** `SELECT ... FOR UPDATE` the stock row, check availability in PHP, then update.
- **Atomic:** one conditional statement, `UPDATE stock_levels SET reserved = reserved + :qty WHERE ... AND on_hand - reserved >= :qty`, then check the affected-row count.

## Decision

Use the atomic conditional update in `ReserveStock`, with lines sorted by product id so every order takes locks in the same order.

## Consequences

- There's no read-then-write gap, so correctness doesn't depend on the isolation level. That's what makes it behave identically on MySQL, MariaDB, PostgreSQL and SQL Server.
- Locks are held only for the statement and the rest of the transaction, not across a PHP round trip.
- Sorted locking prevents deadlocks between multi-line orders (test 2).
- A refused update is followed by a locking read and one more try, so the 409 lists current numbers and never refuses stock that has just arrived. This read is the only extra round trip, and only on refusal.
- The repo keeps a deliberately naive read-then-update version, used only by test 1, to show it oversells under 20 parallel requests while the real one doesn't.
- `SELECT ... FOR UPDATE` is still used where a decision needs several values at once (customer credit exposure).

## Evidence

Test 1, 20 processes each ordering 1 of the last 5 units, recorded on 2026-12-01 (`make test DB=<db> ARGS=--filter=T1 RACE_REPORT=1` prints it). "Sold" counts units on committed orders.

| Version | MySQL | MariaDB | PostgreSQL | SQL Server |
|---|---|---|---|---|
| `ReserveStock` | 5 sold, 15 refused with 409 | same | same | same |
| Naive: check before the transaction, write the total | **20 sold** | **20 sold** | **20 sold** | **20 sold** |
| Naive: check inside the transaction, write the total | **20 sold** | 3 sold, 17 fail with error 1020 | **20 sold** | **20 sold** |
| Naive: check before, then increment | 5 sold, 15 fail on the CHECK (500) | same | same | same |

- The naive versions pause 200 ms between reading and writing. That makes the race reliable to show; it doesn't create it.
- After the first naive run `reserved` is 1, so the CHECK has nothing to object to. Only `stock:reconcile` sees that 20 units are sold.
- MariaDB 11.6+ refuses to write a row that changed since the transaction's snapshot. That prevents the oversell, but leaves 2 of the 5 units unsold because each of the 3 attempts lets one order through and fails the rest.
- The oversell isn't subtle: every run recorded so far sold 20.
