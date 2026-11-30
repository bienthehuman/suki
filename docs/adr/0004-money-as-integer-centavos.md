# ADR 0004: Money as integer centavos

- Status: accepted
- Date: 2026-11-28

## Context

Floats can't represent most decimal amounts exactly. `DECIMAL` works, but behaves differently across the four drivers: some return strings, some lose precision through PHP floats.

## Decision

Store every amount as `BIGINT` centavos, and wrap it in an immutable `Money` value object for arithmetic and formatting (it throws on overflow rather than becoming a float). One currency (PHP), from config.

## Consequences

- Arithmetic is exact, and identical on all four databases.
- Line totals are `qty × unit_price` in integers. Any future percentage (tax, discount) rounds once, with a documented rule, inside `Money`.
- The API returns both the integer and a formatted string, so clients never do money maths.
