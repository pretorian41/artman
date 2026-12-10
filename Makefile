.DEFAULT_GOAL := help
export UID := $(shell id -u)
export GID := $(shell id -g)

COMPOSE := docker compose -f devops/compose.yaml -f devops/compose.override.yaml
PHP     := $(COMPOSE) exec php
CONSOLE := $(PHP) php bin/console

help: ## List commands
	@grep -E '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-16s\033[0m %s\n", $$1, $$2}'

## —— Docker ————————————————————————————————
build: ## Build dev images
	$(COMPOSE) build

up: ## Start the environment (http://localhost:8080)
	$(COMPOSE) up -d --wait

down: ## Stop the environment
	$(COMPOSE) down

logs: ## Logs of all services
	$(COMPOSE) logs -f --tail=100

sh: ## Shell in the php container
	$(PHP) bash

## —— Application ———————————————————————————
install: ## composer install
	$(PHP) composer install

migrate: ## Run Doctrine migrations
	$(CONSOLE) doctrine:migrations:migrate --no-interaction --allow-no-migration

migration: ## Generate a migration from mapping changes
	$(CONSOLE) doctrine:migrations:diff

admin: ## Create an admin: make admin EMAIL=you@example.com
	$(COMPOSE) exec php php bin/console app:admin:create $(EMAIL)

## —— Code quality ——————————————————————————
test-db: ## Prepare the test DB
	$(PHP) php bin/console --env=test doctrine:database:create --if-not-exists
	$(PHP) php bin/console --env=test doctrine:migrations:migrate --no-interaction --allow-no-migration

test: ## PHPUnit
	$(PHP) vendor/bin/phpunit

stan: ## PHPStan
	$(CONSOLE) cache:warmup --env=test >/dev/null
	$(PHP) vendor/bin/phpstan analyse --memory-limit=1G

cs: ## Check code style
	$(PHP) vendor/bin/php-cs-fixer fix --dry-run --diff

cs-fix: ## Fix code style
	$(PHP) vendor/bin/php-cs-fixer fix

test-packages: ## Test each package separately, with its own dependencies (packages/*)
	@for p in translatable-text social-publishing-bundle instagram-bundle pinterest-bundle bulk-import-bundle content-pages-bundle social-links-bundle; do \
		echo "== $$p"; \
		$(COMPOSE) exec -T -w /app/packages/$$p php sh -c 'composer install --no-progress -q && vendor/bin/phpunit' || exit 1; \
	done

qa: cs stan test ## All checks

.PHONY: help build up down logs sh install migrate migration admin test-db test test-packages stan cs cs-fix qa
