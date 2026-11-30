# FastCargo — Container & Development Makefile

COMPOSE ?= $(shell if command -v podman-compose >/dev/null 2>&1; then echo "podman-compose -f compose.yaml"; else echo "docker compose -f compose.yaml"; fi)

.PHONY: up down restart migrate fresh seed logs shell artisan build cache clear npm-build npm-dev settle-latest

# Start all container services in detached mode.
up:
	$(COMPOSE) up -d

# Stop and remove all container services.
down:
	$(COMPOSE) down

# Restart all container services.
restart:
	$(COMPOSE) restart

# Run pending database migrations.
migrate:
	$(COMPOSE) exec php php artisan migrate

# Reset the database and run all migrations with seeders.
fresh:
	$(COMPOSE) exec php php artisan migrate:fresh --seed

# Run database seeders.
seed:
	$(COMPOSE) exec php php artisan db:seed

# Stream logs from all services.
logs:
	$(COMPOSE) logs -f

# Stream logs from a specific service: make logs-php
logs-%:
	$(COMPOSE) logs -f $*

# Open an interactive shell inside the PHP container.
shell:
	$(COMPOSE) exec php sh

# Execute an Artisan command: make artisan CMD="route:list"
artisan:
	$(COMPOSE) exec php php artisan $(CMD)

# Rebuild container images without cache.
build:
	$(COMPOSE) build --no-cache

# Cache configuration, routes, and views for production.
cache:
	$(COMPOSE) exec php php artisan config:cache
	$(COMPOSE) exec php php artisan route:cache
	$(COMPOSE) exec php php artisan view:cache

# Clear all application caches.
clear:
	$(COMPOSE) exec php php artisan config:clear
	$(COMPOSE) exec php php artisan route:clear
	$(COMPOSE) exec php php artisan view:clear
	$(COMPOSE) exec php php artisan cache:clear

# Install npm dependencies and build production frontend assets.
npm-build:
	npm install && npm run build

# Start Vite development server.
npm-dev:
	npm run dev

# Settle the latest pending PayG QRIS transaction via tinker.
settle-latest:
	$(COMPOSE) exec php php artisan tinker --execute="$$tx = \App\Modules\Shared\Models\PaymentTransaction::where('payment_status', 'PENDING')->latest('created_at')->first(); if (!$$tx) { echo 'No pending transaction found.\n'; exit(1); } $$res = app(\App\Modules\Shared\Services\PayGPaymentGatewayService::class)->processSettlement($$tx->transaction_ref); echo 'Settled tx ' . $$tx->transaction_ref . ': ' . ($$res['success'] ? 'SUCCESS' : 'FAILED: ' . $$res['message']) . '\n';"
