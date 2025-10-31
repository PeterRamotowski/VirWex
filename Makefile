# Makefile

.PHONY: help setup build up down test clean logs shell update-db scan check-scanners restart ps stats composer-require composer-require-dev composer-install composer-update composer dump-autoload cache-clear rebuild 

help: ## Show this help
	@echo "Available commands:"
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | sort | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[36m%-20s\033[0m %s\n", $$1, $$2}'

setup: ## Setup the environment
	@chmod +x scripts/*.sh
	@./scripts/setup.sh

build: ## Build the Docker images
	docker compose build

up: ## Start the production environment
	docker compose up -d

down: ## Stop all containers
	docker compose down

test: ## Run tests (with cleaner output)
	@chmod +x scripts/tests.sh
	@./scripts/tests.sh

clean: ## Clean up containers and volumes
	docker compose down -v
	docker system prune -f

logs: ## Show logs
	docker compose logs -f

shell: ## Access app container shell
	docker compose exec app bash

update-db: ## Update malware databases
	@chmod +x scripts/*.sh
	@./scripts/update-malware-db.sh

scan: ## Run malware scan (usage: make scan TARGET=/path/to/scan)
	@chmod +x scripts/*.sh
	@./scripts/run-scan.sh $(TARGET)

check-scanners: ## Check availability of all malware scanners
	@chmod +x scripts/*.sh
	@./scripts/check-scanners-docker.sh

restart: ## Restart all services
	docker compose restart

ps: ## Show running containers
	docker compose ps

stats: ## Show container stats
	docker stats

composer-require: ## Add a new package (usage: make composer-require PACKAGE=vendor/package)
	@if [ -z "$(PACKAGE)" ]; then \
		echo "Usage: make composer-require PACKAGE=vendor/package"; \
		exit 1; \
	fi
	./scripts/composer.sh require $(PACKAGE)
	$(MAKE) rebuild

composer-require-dev: ## Add a new dev package (usage: make composer-require-dev PACKAGE=vendor/package)
	@if [ -z "$(PACKAGE)" ]; then \
		echo "Usage: make composer-require-dev PACKAGE=vendor/package"; \
		exit 1; \
	fi
	./scripts/composer.sh require --dev $(PACKAGE)
	$(MAKE) rebuild

composer-install: ## Install Composer dependencies
	./scripts/composer.sh install

composer-update: ## Update Composer dependencies
	./scripts/composer.sh update

composer: ## Run any composer command (usage: make composer CMD=audit)
	@if [ -z "$(CMD)" ]; then \
		echo "Usage: make composer CMD=<command> (e.g., make composer CMD=audit)"; \
		exit 1; \
	fi
	./scripts/composer.sh $(CMD)

# Pattern rule for composer simple commands - allows 'make composer-audit', 'make composer-show', etc.
composer-%:
	./scripts/composer.sh $*

dump-autoload: ## Regenerate Composer autoloader
	@if docker compose ps app 2>/dev/null | grep -q "Up"; then \
		docker compose exec app composer dump-autoload; \
	else \
		echo "No app container running. Start with 'make up' first."; \
		exit 1; \
	fi

cache-clear: ## Clear Symfony cache and regenerate autoloader
	@if docker compose ps app 2>/dev/null | grep -q "Up"; then \
		echo "Regenerating Composer autoloader..."; \
		docker compose exec app composer dump-autoload; \
		echo "Clearing cache in production environment..."; \
		docker compose exec app php bin/console cache:clear --no-warmup; \
		docker compose exec app php bin/console cache:warmup; \
		echo "Clearing Redis cache..."; \
		docker compose exec redis redis-cli FLUSHALL; \
	else \
		echo "No app container running. Start with 'make up' first."; \
		exit 1; \
	fi

rebuild: ## Rebuild containers after dependency changes
	docker compose build
	@if docker compose ps | grep -q "Up"; then \
		docker compose restart; \
	fi
