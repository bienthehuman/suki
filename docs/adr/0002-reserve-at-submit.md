# ADR 0002: Reserve stock at submit, not at approval

- Status: accepted
- Date: 2026-11-28

## Context

Stock could be reserved when the customer submits, or later when the order is approved. Reserving at approval means a customer can be told "accepted" and then discover the goods are gone while a manager reviews their credit.

## Decision

Reserve at submit, inside the `SubmitOrder` transaction, including for orders that go to `pending_approval`. Rejecting or cancelling releases the reservation.

## Consequences

- An accepted order is a promise: the customer learns about shortages immediately, as one 409 listing every short line.
- Orders waiting for credit approval tie up stock. The approval queue shows how long each has waited, and a stale-pending report is in the v1 backlog.
- Pending orders count toward credit exposure, so a customer can't stack several pending orders.
