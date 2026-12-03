DOCKER_COMPOSE := docker compose
RUN := $(DOCKER_COMPOSE) run --rm --no-deps
PHP := $(RUN) php

.PHONY: install test test-unit test-functional test-integration test-mysql test-mariadb test-postgres test-swoole test-swow stan sh build

install: ## Install composer dependencies inside the container
	$(PHP) composer install

test: ## Run all test suites (Unit + Functional + Integration)
	$(PHP) vendor/bin/phpunit

test-unit: ## Run the Unit test suite
	$(PHP) vendor/bin/phpunit --testsuite Unit

test-functional: ## Run the Functional test suite
	$(PHP) vendor/bin/phpunit --testsuite Functional

test-integration: ## Run the Integration test suite
	$(PHP) vendor/bin/phpunit --testsuite Integration

test-mysql: ## Run the server-database tests against MySQL
	$(DOCKER_COMPOSE) up -d --wait mysql
	$(RUN) -e CYCLE_TEST_DRIVER=mysql -e CYCLE_TEST_HOST=mysql -e CYCLE_TEST_PORT=3306 \
		-e CYCLE_TEST_DATABASE=cycle -e CYCLE_TEST_USER=root -e CYCLE_TEST_PASSWORD=root \
		php vendor/bin/phpunit --filter DsnConnectionTest

test-mariadb: ## Run the server-database tests against MariaDB
	$(DOCKER_COMPOSE) up -d --wait mariadb
	$(RUN) -e CYCLE_TEST_DRIVER=mysql -e CYCLE_TEST_HOST=mariadb -e CYCLE_TEST_PORT=3306 \
		-e CYCLE_TEST_DATABASE=cycle -e CYCLE_TEST_USER=root -e CYCLE_TEST_PASSWORD=root \
		php vendor/bin/phpunit --filter DsnConnectionTest

test-postgres: ## Run the server-database tests against PostgreSQL
	$(DOCKER_COMPOSE) up -d --wait postgres
	$(RUN) -e CYCLE_TEST_DRIVER=pgsql -e CYCLE_TEST_HOST=postgres -e CYCLE_TEST_PORT=5432 \
		-e CYCLE_TEST_DATABASE=cycle -e CYCLE_TEST_USER=postgres -e CYCLE_TEST_PASSWORD=postgres \
		php vendor/bin/phpunit --filter DsnConnectionTest

test-swoole: ## Run the test suite with ext-swoole (Swoole coroutine context driver)
	$(DOCKER_COMPOSE) run --rm --no-deps php-swoole vendor/bin/phpunit

test-swow: ## Run the test suite with ext-swow (Swow coroutine context driver)
	$(DOCKER_COMPOSE) run --rm --no-deps php-swow vendor/bin/phpunit

stan: ## Run PHPStan
	$(PHP) vendor/bin/phpstan analyse --memory-limit=512M

lint:
	$(PHP) vendor/bin/phplint lint
	$(PHP) vendor/bin/php-cs-fixer fix --dry-run --diff

fix-style:
	$(PHP) vendor/bin/php-cs-fixer fix

sh: ## Open a shell in the PHP container
	$(DOCKER_COMPOSE) run --rm --no-deps php bash

build: ## (Re)build the PHP image
	$(DOCKER_COMPOSE) build php
