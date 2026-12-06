# Everything runs inside the `app` container (PHP 8.4). The host needs only Docker and make.
COMPOSE := docker compose
# Build the image with the host user's ids so files in the bind mount stay editable.
export HOST_UID ?= $(shell id -u)
export HOST_GID ?= $(shell id -g)
APP     := $(COMPOSE) exec -T app
RUN     := $(COMPOSE) run --rm --no-deps -T app

# Which database `make test` runs against: mysql (default), mariadb, pgsql or sqlsrv.
DB ?= mysql
DB_ENV_mysql   := -e DB_CONNECTION=mysql   -e DB_HOST=mysql   -e DB_PORT=3306 -e DB_ROOT_USERNAME=root     -e DB_ROOT_PASSWORD=root
DB_ENV_mariadb := -e DB_CONNECTION=mariadb -e DB_HOST=mariadb -e DB_PORT=3306 -e DB_ROOT_USERNAME=root     -e DB_ROOT_PASSWORD=root
DB_ENV_pgsql   := -e DB_CONNECTION=pgsql   -e DB_HOST=pgsql   -e DB_PORT=5432 -e DB_ROOT_USERNAME=postgres -e DB_ROOT_PASSWORD=postgres
DB_ENV_sqlsrv  := -e DB_CONNECTION=sqlsrv  -e DB_HOST=sqlsrv  -e DB_PORT=1433 -e DB_ROOT_USERNAME=sa       -e DB_ROOT_PASSWORD=Suki-Dev-Root-1 -e DB_TRUST_SERVER_CERTIFICATE=true
# SNAPSHOT=1 turns on READ COMMITTED SNAPSHOT for DB=sqlsrv (docs/DB_PORTABILITY.md).
TEST_RUN := $(COMPOSE) run --rm --no-deps -T $(DB_ENV_$(DB)) -e RACE_REPORT=$(RACE_REPORT) -e DB_READ_COMMITTED_SNAPSHOT=$(SNAPSHOT) -e DB_DATABASE=suki_test app
# GITHUB_STEP_SUMMARY reaches the container so CI shows the coverage table on the job's page.
COVERAGE_RUN := $(COMPOSE) run --rm --no-deps -T $(DB_ENV_mysql) -e DB_DATABASE=suki_test -e GITHUB_STEP_SUMMARY=$(if $(GITHUB_STEP_SUMMARY),/var/www/.step-summary) $(if $(GITHUB_STEP_SUMMARY),-v $(GITHUB_STEP_SUMMARY):/var/www/.step-summary) app
ACTIONS_COVERAGE_FLOOR ?= 0

# Scramble reads column types from a live schema. Always MySQL, in a database of
# its own that is rebuilt each time, so the spec never depends on dev data.
OPENAPI_RUN := $(COMPOSE) run --rm --no-deps -T $(DB_ENV_mysql) -e DB_DATABASE=suki_openapi -e APP_URL=http://localhost:8280 app

# The web client's toolchain (docker/web): Node, pnpm and Playwright's Chromium.
WEB_RUN := $(COMPOSE) --profile web run --rm --no-deps -T web

# e2e's own API (service api-e2e in compose.yaml): database suki_e2e and its own Redis
# databases, so a run never touches the dev demo data. One-off commands run in that
# service too, so they see the same environment.
E2E_RUN := $(COMPOSE) --profile e2e run --rm --no-deps -T api-e2e

ifeq ($(DB_ENV_$(DB)),)
$(error Unknown DB=$(DB). Use mysql, mariadb, pgsql or sqlsrv)
endif

.PHONY: up deps image install down reset shell test coverage unit lint fmt fmt-check stan openapi plans plan migrate fresh help web web-image web-install web-check web-fmt e2e e2e-db

# The roles must exist before the app starts: its health check pings the database
# as the app role, so `--wait` would never finish on an empty volume.
up: deps ## Build and start the stack, install dependencies, create roles, migrate
	$(COMPOSE) up -d --wait mysql redis
	$(RUN) php artisan db:bootstrap --database=suki --database=suki_test
	$(RUN) php artisan migrate --database=owner --force
	$(COMPOSE) up -d --wait

deps: image install ## Build the image, install dependencies, create .env and the app key

image: ## Build the app image
	$(COMPOSE) build

install: ## Install Composer dependencies, create .env and the app key (image must exist)
	$(RUN) composer install --no-interaction --no-progress
	$(RUN) sh -c '[ -f .env ] || cp .env.example .env'
	$(RUN) sh -c 'grep -q "^APP_KEY=base64" .env || php artisan key:generate --no-interaction'

down: ## Stop the stack (keeps data)
	$(COMPOSE) --profile '*' down

reset: ## Stop the stack and delete its data
	$(COMPOSE) --profile '*' down -v

shell: ## Open a shell in the app container
	$(COMPOSE) exec app bash

test: ## Run the full suite against DB (default mysql), e.g. `make test DB=pgsql`
	$(COMPOSE) --profile $(DB) up -d --wait $(DB)
	$(TEST_RUN) php artisan db:bootstrap
	$(TEST_RUN) php artisan test --compact $(ARGS)

coverage: ## Run the full suite on MySQL with coverage, and check app/Actions against its floor
	$(COMPOSE) --profile mysql up -d --wait mysql
	$(COVERAGE_RUN) php artisan db:bootstrap
	$(COVERAGE_RUN) php -d pcov.enabled=1 vendor/bin/pest --compact --coverage-clover=storage/coverage/clover.xml $(ARGS)
	$(COVERAGE_RUN) php ../scripts/actions-coverage.php storage/coverage/clover.xml $(ACTIONS_COVERAGE_FLOOR)

unit: ## Run only the unit tests (no database)
	$(RUN) vendor/bin/pest --testsuite=Unit --compact

lint: fmt-check stan ## Format check and static analysis

fmt: ## Format PHP with Pint
	$(RUN) vendor/bin/pint

fmt-check:
	$(RUN) vendor/bin/pint --test

stan: ## Larastan
	$(RUN) vendor/bin/phpstan analyse --no-progress --memory-limit=1G

openapi: ## Regenerate api/openapi.json from the code (commit the result)
	$(COMPOSE) up -d --wait mysql
	$(OPENAPI_RUN) php artisan db:bootstrap
	$(OPENAPI_RUN) php artisan migrate:fresh --database=owner --force
	$(OPENAPI_RUN) php artisan scramble:export --path=openapi.json

PLANS_RUN = $(COMPOSE) run --rm --no-deps -T $(DB_ENV_$(DB)) -e DB_DATABASE=suki_plans app

plans: ## Save the report queries' execution plans on all four databases (commit app/Reports/plans)
	for db in mysql mariadb pgsql sqlsrv; do $(MAKE) --no-print-directory plan DB=$$db || exit 1; done

plan: ## Save the report plans on DB only: its own database, the demo seed and PlanVolumeSeeder
	$(COMPOSE) --profile $(DB) up -d --wait $(DB)
	$(PLANS_RUN) php artisan db:bootstrap
	$(PLANS_RUN) php artisan migrate:fresh --database=owner --force
	$(PLANS_RUN) php artisan db:seed --force
	$(PLANS_RUN) php artisan db:seed --class=PlanVolumeSeeder --force
	$(PLANS_RUN) php artisan report:ar-aging --plan
	$(PLANS_RUN) php artisan report:sales-by-customer --plan

migrate: ## Run migrations as the owner role
	$(APP) php artisan migrate --database=owner

fresh: ## Drop all tables and re-run migrations and seeders
	$(APP) php artisan migrate:fresh --database=owner
	$(APP) php artisan db:seed

web: web-image ## Start the web client's dev server on http://localhost:8281 (needs `make up`)
	$(COMPOSE) --profile web up -d --wait web

web-image: ## Build the web toolchain image
	$(COMPOSE) --profile web build web

web-install: ## Install the web client's dependencies from the lockfile
	$(WEB_RUN) pnpm install --frozen-lockfile

web-check: web-install ## Format check, lint, typecheck, unit tests and a production build of the web client
	$(WEB_RUN) sh -c "pnpm format:check && pnpm lint && pnpm typecheck && pnpm test && pnpm build"
	@# A production build leaves the style guide out (docs/DESIGN_SYSTEM.md).
	$(WEB_RUN) sh -c "! grep -rlq 'Measured contrast' dist/assets" || (echo "The style guide is in the production build." && exit 1)

web-fmt: ## Format the web client with Prettier
	$(WEB_RUN) pnpm format

e2e: web-install e2e-db ## Playwright with the axe gate, light and dark, against a production build and e2e's own database
	$(WEB_RUN) env CI=$(CI) API_PROXY=http://api-e2e:8000 pnpm e2e

e2e-db: ## Rebuild and seed e2e's database (suki_e2e) and start its API (needs `make up` once)
	$(COMPOSE) up -d --wait mysql redis
	$(E2E_RUN) php artisan db:bootstrap
	$(E2E_RUN) php artisan migrate:fresh --database=owner --force
	$(E2E_RUN) php artisan db:seed --force
	@# Sign-in rate limits and other cached state from the last run.
	$(E2E_RUN) php artisan cache:clear
	$(COMPOSE) --profile e2e up -d --wait api-e2e queue-e2e

help:
	@grep -E '^[a-z0-9-]+:.*## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*## "}; {printf "  %-10s %s\n", $$1, $$2}'
