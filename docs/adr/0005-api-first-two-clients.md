# ADR 0005: API-first, with two clients

- Status: accepted
- Date: 2026-11-28

## Context

A Laravel monolith with Inertia would be quicker to build. But the warehouse app is a native MAUI client, and it must obey exactly the same rules as the web.

## Decision

One versioned Laravel API (`/api/v1`) holds every business rule. The React web app and the MAUI warehouse app are both plain clients: cookie auth for the web, device tokens for the phones. The Scramble-generated OpenAPI spec is the contract, committed and drift-checked in CI.

## Consequences

- No client can bypass a rule, because there's only one place rules live.
- Building the MAUI app later doesn't risk the API: it generates its client from a stable spec.
- More upfront work: CORS and CSRF set-up, an explicit error contract, cursor pagination, and idempotency for retries.
