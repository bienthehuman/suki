# Deploying Suki

Suki isn't hosted ([ADR 0007](docs/adr/0007-codespaces-demo-no-paid-host.md)), but the production stack is built, booted and checked in CI on every pull request. It runs on any Linux host with Docker Compose v2, a domain pointing at it, and ports 80 and 443 open.

## First deploy

```bash
(umask 077 && scripts/generate-secrets.sh suki.example.com > .env.production)
```

```bash
scripts/deploy.sh
```

The database starts empty: production never seeds demo data. Create the first admin; the command asks for the password, so it stays out of your shell history:

```bash
docker compose -f compose.prod.yaml --env-file .env.production exec app php artisan users:create-admin you@example.com --name="Your Name"
```

That admin adds everyone else on the Users screen, and the warehouses, products, price lists and customers on theirs (or products in bulk by CSV import). The same command is the way back in if no admin can sign in.

Then check the deployment from the outside. With a login, the smoke test also signs in:

```bash
SMOKE_EMAIL=you@example.com SMOKE_PASSWORD='…' scripts/smoke.sh https://suki.example.com
```

The web app is at the domain's root and the API under `/api/v1`, from one container, so sign-in cookies stay same-origin. FrankenPHP (Caddy) obtains and renews the HTTPS certificate. **Back up `.env.production`**: MySQL creates its roles from it only when its volume is empty, and changing `APP_KEY` invalidates sessions.

## Later deploys

Pull, then run `scripts/deploy.sh` again. It builds the image, migrates, then replaces the `app`, `scheduler` and `worker` containers, waiting until each is healthy; it never deletes data. Migrations run while the old version is still serving, so they must be compatible with it. There is a short interruption while the container is replaced, and no automatic rollback.

## Web client on another host

The image serves the web app itself, so this is rarely needed. To serve a build from elsewhere, set `WEB_DOMAIN` (for example `app.example.com`). It must share the API's parent domain, because login uses same-site cookies.

## Email

Until a mail server is set, emails such as the morning low-stock digest are written to the worker's log (`docker compose -f compose.prod.yaml logs worker`). To send them, add to `.env.production` and deploy again:

```bash
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=suki
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=suki@example.com
```

The `worker` container sends queued email and runs queued jobs, such as CSV imports. Its health check fails if it stops looking for work. Imported files and their error reports are kept on the `imports` volume, which the app and the worker share; nothing deletes them yet.

## Scheduled jobs

The `scheduler` container runs these, in Manila time:

| When | Command | What |
|---|---|---|
| 02:00 | `stock:reconcile` | Checks every stock level against its ledger, and logs any drift as critical |
| 03:00 | `idempotency:prune` | Forgets warehouse `Idempotency-Key`s older than 7 days |
| 07:00 | `stock:low-digest` | Queues the low-stock email to admins and warehouse staff, which the `worker` sends |

Its health check fails if it stops ticking (a heartbeat file touched every minute).

## Roles and secrets

| Container | Knows |
|---|---|
| `mysql` | root, owner and app passwords |
| `migrate` (one-off) | owner and app passwords, `APP_KEY` |
| `app`, `scheduler`, `worker` | app password, `APP_KEY`, the mail password if set |
| `gotenberg` | nothing: it turns the invoice HTML the app sends into a PDF, and publishes no port |

The app runs as an ordinary user with every Linux capability dropped, and its database role can't change the schema or rewrite append-only tables. Anyone who can run Docker on the host can read every secret.

## Not covered yet

- **Backups.** Schedule `mysqldump` before holding real data.
- **A TLS-terminating proxy in front.** Trusted proxies aren't configured, so client IPs (and the login rate limit) would be wrong. Let Caddy terminate TLS.
- **Alerting.** `stock:reconcile` runs nightly and logs drift as critical; nothing forwards that log.
- **Databases other than MySQL** in the production stack.
- **Per-IP login limit.** The limit is per email and IP. Add one before exposing this publicly (see the backlog).
