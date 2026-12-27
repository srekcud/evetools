.PHONY: help build up down logs shell db-create db-migrate db-diff jwt-keys test test-unit test-integration test-functional test-db install sde-import base-build deploy infection infection-core deptrac

help: ## Show this help
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | sort | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[36m%-20s\033[0m %s\n", $$1, $$2}'

build: ## Build Docker images
	docker compose build

up: ## Start all containers
	docker compose up -d

down: ## Stop all containers
	docker compose down

logs: ## View container logs
	docker compose logs -f

shell: ## Open a shell in the app container
	docker compose exec app sh

install: ## Install dependencies
	docker compose exec app composer install

db-create: ## Create database
	docker compose exec app php bin/console doctrine:database:create --if-not-exists

db-migrate: ## Run database migrations
	docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction

db-diff: ## Generate a migration by comparing entities with database
	docker compose exec app php bin/console doctrine:migrations:diff

jwt-keys: ## Generate JWT keypair
	docker compose exec app php bin/console lexik:jwt:generate-keypair --overwrite

TEST_WORKERS ?= 8
PHP_TEST = php -d opcache.enable_cli=1
PARATEST = docker compose exec app $(PHP_TEST) vendor/bin/paratest --processes=$(TEST_WORKERS) --no-coverage --passthru-php="'-d' 'opcache.enable_cli=1'"

test: ## Run all test suites in parallel (requires: make test-db)
	$(PARATEST)

test-unit: ## Run unit tests only
	$(PARATEST) --testsuite=Unit

test-integration: ## Run integration tests (requires: make test-db)
	$(PARATEST) --testsuite=Integration

test-functional: ## Run functional tests (requires: make test-db)
	$(PARATEST) --testsuite=Functional

test-db: ## (Re)create the test databases: eve_app_test, plus eve_app_test1..N for the parallel workers
	@printf '%s\n' base $$(seq 1 $(TEST_WORKERS)) | xargs -P 0 -I{} sh -c '\
		token={}; [ "$$token" = base ] && token=; \
		run() { docker compose exec -T -e TEST_TOKEN=$$token app php bin/console "$$@" --env=test -q; }; \
		run doctrine:database:drop --if-exists --force && run doctrine:database:create && run doctrine:migrations:migrate --no-interaction \
		&& echo "eve_app_test$$token ready" || { echo "eve_app_test$$token failed" >&2; exit 255; }'

test-coverage: ## Run tests with coverage
	docker compose exec app php bin/phpunit --coverage-html var/coverage

infection: ## Mutation testing report in var/infection/ (usage: make infection FILTER=src/Service/Industry)
	docker compose exec app php -d memory_limit=2G vendor/bin/infection --threads=max --with-uncovered $(if $(FILTER),--filter=$(FILTER))

infection-core: ## Mutation testing of the Industry core, fails under the MSI ratchet of infection-core.json5
	docker compose exec app php -d memory_limit=2G vendor/bin/infection --configuration=infection-core.json5 --threads=max --with-uncovered

deptrac: ## Architecture layer dependency check, fails on a violation not listed in skip_violations
	docker compose exec app php vendor/bin/deptrac analyse --no-progress

cc: ## Clear cache
	docker compose exec app php bin/console cache:clear

messenger: ## Start messenger consumer
	docker compose exec app php bin/console messenger:consume async -vv

scheduler: ## Start scheduler consumer
	docker compose exec app php bin/console messenger:consume scheduler_default -vv

worker-restart: ## Restart worker container
	docker compose restart worker

ps: ## Show running containers
	docker compose ps

reset: ## Reset database (drop and recreate)
	docker compose exec app php bin/console doctrine:database:drop --force --if-exists
	docker compose exec app php bin/console doctrine:database:create
	docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction

sde-import: ## Import EVE Online Static Data Export (SDE)
	docker compose exec app php bin/console app:sde:import --force

ansiblex-sync: ## Sync Ansiblex gates (usage: make ansiblex-sync CHARACTER="name")
	docker compose exec app php bin/console app:ansiblex:sync "$(CHARACTER)"

# ─── Base image ───
base-build: ## Build base image (run when PHP version or extensions change)
	docker build -f Dockerfile.base -t evetools-base:latest .

# ─── Production deployment ───
deploy: ## Deploy a released version on the production server (usage: make deploy VERSION=V0.14), normally run by the Release workflow
	bin/deploy $(VERSION)
