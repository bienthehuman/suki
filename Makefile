# Everything runs inside the `app` container (PHP 8.4). The host needs only Docker and make.
COMPOSE := docker compose
APP     := $(COMPOSE) exec -T app

.PHONY: up down reset shell test lint fmt fmt-check stan migrate fresh help

up: ## Build and start the stack, install dependencies, migrate
	$(COMPOSE) up -d --build --wait
	$(APP) composer install --no-interaction --no-progress
	$(APP) sh -c '[ -f .env ] || cp .env.example .env'
	$(APP) sh -c 'grep -q "^APP_KEY=base64" .env || php artisan key:generate --no-interaction'
	$(APP) php artisan migrate --force

down: ## Stop the stack (keeps data)
	$(COMPOSE) down

reset: ## Stop the stack and delete its data
	$(COMPOSE) down -v

shell: ## Open a shell in the app container
	$(COMPOSE) exec app bash

test: ## Run the test suite against MySQL
	$(APP) php artisan test --compact

lint: fmt-check stan ## Format check and static analysis

fmt: ## Format PHP with Pint
	$(APP) vendor/bin/pint

fmt-check:
	$(APP) vendor/bin/pint --test

stan: ## Larastan
	$(APP) vendor/bin/phpstan analyse --no-progress --memory-limit=1G

migrate:
	$(APP) php artisan migrate

fresh: ## Drop all tables and re-run migrations and seeders
	$(APP) php artisan migrate:fresh --seed

help:
	@grep -E '^[a-z-]+:.*## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*## "}; {printf "  %-10s %s\n", $$1, $$2}'
