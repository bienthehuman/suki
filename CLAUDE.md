# Suki: notes for coding agents

Read [docs/README.md](docs/README.md) first. The docs are the source of truth; update them in the same PR when the design changes.

## Environment quirks

- **Run PHP only in the container.** The host CLI is PHP 8.3, but the project needs 8.4 (Pest 5 and Symfony 8 require it). Use `make` targets, or `docker compose exec -T app <cmd>` with the stack up, or `docker compose run --rm --no-deps -T app <cmd>` with it down.
- **`composer.json` pins `config.platform.php` to 8.4.28.** Symfony 8 needs at least 8.4.1, so don't lower it to `8.4.0`.
- **Ports:** API 8280, Mailpit 8225, MySQL 13306, all bound to 127.0.0.1. Other local projects use 8000 and 8025.
- **Tests:** feature tests use MySQL database `suki_test`, created by `docker/mysql/init.sql` on the first start of an empty volume. If it's missing, run `make reset && make up`. Unit tests don't touch a database.
- **Larastan** analyses `app`, `config`, `database`, `routes` and `bootstrap`. Pest test files are excluded, because PHPStan can't see the rebound `$this` in Pest closures.
- Use `--compact` (or `make test`) for test output, to keep logs short.

## Rules

- Business rules live in action classes (`api/app/Actions`); controllers stay thin. See docs/ARCHITECTURE.md.
- Never add AI attribution to commits or PRs. Past clients are never named.
- One slice per branch and PR, with "decisions to check" in the PR body.
