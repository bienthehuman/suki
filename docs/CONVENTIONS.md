# Conventions

> Status: **accepted** (2026-11-28).

## Code

- **Thin controllers.** Validate with a form request, authorize with a policy, call one action, return a resource. Nothing else.
- **Actions** live in `app/Actions/<Area>/<Verb><Noun>.php`, are `final`, and have one public `handle()` method. Each one owns its transaction and writes its audit row.
- **No business rules in models, controllers, jobs or the web client.** Models hold relations, casts and scopes only.
- **Domain exceptions** for rule failures (`InsufficientStock`, `InvalidTransition`, ...), each mapped to one problem `type`.
- **Money** is always `Money`, never `int` in signatures. Quantities are `int`.
- **Larastan level 9 with no baseline.** Pint uses the Laravel preset.
- **Names.** Tables are plural `snake_case`; statuses are `snake_case` strings; routes are kebab-case nouns, with actions as `POST /{resource}/{id}/{verb}`.

## Tests

| Folder | Runs on | Purpose |
|---|---|---|
| `tests/Unit` | SQLite, in memory | Pure logic: `Money`, `PriceResolver`, the transition table |
| `tests/Feature` | All four databases | Actions and HTTP endpoints through the real database, migrated as `owner` and run as `app` |
| `tests/Concurrency` | All four databases | Real parallel processes (`Tests\Concurrency\Parallel`), with committed data |
| `tests/Unit/Docs` | No database | Doc-match tests: problem types (0.4), permission matrix and transition table (0.5). They read `docs/` directly |

- Every acceptance test is named after its number, e.g. `it('T1: reserves exactly the last 5 units under 20 parallel submits')`, so the README can link straight to it.
- Every bug fix starts with a failing test.

## Git and PRs

- Branches: `<type>/<slice>-<slug>`, e.g. `feat/1.4-reservations`, `docs/phase-0-design`.
- PR titles are conventional commits: `feat(stock): reserve stock atomically (#12)`. Squash-merge only.
- The PR template has a summary, a test plan, decisions to check, and the docs updated.
- No AI attribution in commits or PRs. Past clients aren't named anywhere.

## Docs

- `docs/` is the source of truth. A design change updates the doc in the same PR.
- Tables that code depends on sit between `<!-- name:start -->` and `<!-- name:end -->` markers, and a test checks them against the code.
- A new hard-to-reverse decision gets an ADR: `docs/adr/NNNN-kebab-title.md` (context, decision, consequences).
