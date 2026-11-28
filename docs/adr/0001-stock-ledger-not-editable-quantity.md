# ADR 0001: Stock is a ledger, not an editable quantity

- Status: accepted
- Date: 2026-11-28

## Context

Stock can be stored as a number that people edit, or as the sum of an append-only list of movements. Editable quantities are simpler, but they lose the reason behind every change, and drift silently when two writers race.

## Decision

Stock changes only by posting a movement through `PostStockMovement`, which inserts into `stock_movements` and updates `stock_levels` in the same transaction. `stock_levels` is a read model. A cycle count posts the difference as a `count` movement and never overwrites `on_hand`. Mistakes are corrected by reversing movements, never by editing them. The app's database role can't `UPDATE` or `DELETE` the ledger.

## Consequences

- Every unit has a history: who moved it, why, and against which order.
- The invariant `on_hand = sum(qty)` is testable (test 7) and checked nightly by `stock:reconcile`.
- Writes are slightly heavier (insert + update), and corrections need a reversal UI instead of an edit box.
