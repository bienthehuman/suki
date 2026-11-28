# ADR 0007: Codespaces demo instead of a paid host

- Status: accepted
- Date: 2026-11-28

## Context

The new-project playbook says to deploy a walking skeleton in phase 0: on the last project, leaving hosting to the end was the only thing that blocked the portfolio goal. This project's plan says "deployable but not hosted", to avoid running costs for a demo.

## Decision

No paid host. Instead:
- **The production stack is exercised from the skeleton onwards.** CI builds `compose.prod.yaml` on every PR, boots it, and runs a smoke test (health check, demo login, place an order).
- **Codespaces is the live demo.** An "Open in Codespaces" button starts the dev container with seeded data and a demo login for each role.
- `DEPLOY.md` and a deploy script cover running it on any Docker host.

## Consequences

- There's no URL a reviewer can open without a GitHub account. The README's video and screenshots cover the five-minute view; Codespaces covers the 30-minute check.
- Production-only problems (HTTPS, proxies, real mail) aren't exercised continuously. If that becomes a gap, adding a cheap VPS is a small step because the stack already boots in CI.
