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
- The repo keeps a deliberately naive read-then-update version, used only by test 1, to show it oversells under 20 parallel requests while the real one doesn't.
- `SELECT ... FOR UPDATE` is still used where a decision needs several values at once (customer credit exposure).
