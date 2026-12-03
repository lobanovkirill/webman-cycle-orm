DOCKER_COMPOSE := docker compose
RUN := $(DOCKER_COMPOSE) run --rm --no-deps
PHP := $(RUN) php
# Server-database runs cover the DSN smoke test plus the relation/inheritance
# matrices and the non-HTTP context test (they pick the CYCLE_TEST_* env up
# through tests/Fixture/ServerDatabase).
SERVER_DB_FILTER := DsnConnectionTest|Relation|Inheritance|NonHttp
# Optional: `make test-mysql CONNECTION_SOURCE=per-context` reruns the
# server-database tests with another connection strategy (default: pooled;
# NonHttpContextTest defaults to per-context).
CONN_SRC := $(if $(CONNECTION_SOURCE),-e CYCLE_TEST_CONNECTION_SOURCE=$(CONNECTION_SOURCE))

.PHONY: install test test-unit test-functional test-integration test-mysql test-mariadb test-postgres test-mysql-swoole test-mysql-swow test-mariadb-swoole test-mariadb-swow test-postgres-swoole test-postgres-swow test-swoole test-swow stan sh build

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
	$(RUN) $(CONN_SRC) -e CYCLE_TEST_DRIVER=mysql -e CYCLE_TEST_HOST=mysql -e CYCLE_TEST_PORT=3306 \
		-e CYCLE_TEST_DATABASE=cycle -e CYCLE_TEST_USER=root -e CYCLE_TEST_PASSWORD=root \
		php vendor/bin/phpunit --filter '$(SERVER_DB_FILTER)'

test-mariadb: ## Run the server-database tests against MariaDB
	$(DOCKER_COMPOSE) up -d --wait mariadb
	$(RUN) $(CONN_SRC) -e CYCLE_TEST_DRIVER=mysql -e CYCLE_TEST_HOST=mariadb -e CYCLE_TEST_PORT=3306 \
		-e CYCLE_TEST_DATABASE=cycle -e CYCLE_TEST_USER=root -e CYCLE_TEST_PASSWORD=root \
		php vendor/bin/phpunit --filter '$(SERVER_DB_FILTER)'

test-postgres: ## Run the server-database tests against PostgreSQL
	$(DOCKER_COMPOSE) up -d --wait postgres
	$(RUN) $(CONN_SRC) -e CYCLE_TEST_DRIVER=pgsql -e CYCLE_TEST_HOST=postgres -e CYCLE_TEST_PORT=5432 \
		-e CYCLE_TEST_DATABASE=cycle -e CYCLE_TEST_USER=postgres -e CYCLE_TEST_PASSWORD=postgres \
		php vendor/bin/phpunit --filter '$(SERVER_DB_FILTER)'

test-mysql-swoole: ## Run the server-database tests against MySQL under Swoole
	$(DOCKER_COMPOSE) up -d --wait mysql
	$(RUN) $(CONN_SRC) -e CYCLE_TEST_DRIVER=mysql -e CYCLE_TEST_HOST=mysql -e CYCLE_TEST_PORT=3306 \
		-e CYCLE_TEST_DATABASE=cycle -e CYCLE_TEST_USER=root -e CYCLE_TEST_PASSWORD=root \
		php-swoole vendor/bin/phpunit --filter '$(SERVER_DB_FILTER)'

test-mysql-swow: ## Run the server-database tests against MySQL under Swow
	$(DOCKER_COMPOSE) up -d --wait mysql
	$(RUN) $(CONN_SRC) -e CYCLE_TEST_DRIVER=mysql -e CYCLE_TEST_HOST=mysql -e CYCLE_TEST_PORT=3306 \
		-e CYCLE_TEST_DATABASE=cycle -e CYCLE_TEST_USER=root -e CYCLE_TEST_PASSWORD=root \
		php-swow vendor/bin/phpunit --filter '$(SERVER_DB_FILTER)'

test-mariadb-swoole: ## Run the server-database tests against MariaDB under Swoole
	$(DOCKER_COMPOSE) up -d --wait mariadb
	$(RUN) $(CONN_SRC) -e CYCLE_TEST_DRIVER=mysql -e CYCLE_TEST_HOST=mariadb -e CYCLE_TEST_PORT=3306 \
		-e CYCLE_TEST_DATABASE=cycle -e CYCLE_TEST_USER=root -e CYCLE_TEST_PASSWORD=root \
		php-swoole vendor/bin/phpunit --filter '$(SERVER_DB_FILTER)'

test-mariadb-swow: ## Run the server-database tests against MariaDB under Swow
	$(DOCKER_COMPOSE) up -d --wait mariadb
	$(RUN) $(CONN_SRC) -e CYCLE_TEST_DRIVER=mysql -e CYCLE_TEST_HOST=mariadb -e CYCLE_TEST_PORT=3306 \
		-e CYCLE_TEST_DATABASE=cycle -e CYCLE_TEST_USER=root -e CYCLE_TEST_PASSWORD=root \
		php-swow vendor/bin/phpunit --filter '$(SERVER_DB_FILTER)'

test-postgres-swoole: ## Run the server-database tests against PostgreSQL under Swoole
	$(DOCKER_COMPOSE) up -d --wait postgres
	$(RUN) $(CONN_SRC) -e CYCLE_TEST_DRIVER=pgsql -e CYCLE_TEST_HOST=postgres -e CYCLE_TEST_PORT=5432 \
		-e CYCLE_TEST_DATABASE=cycle -e CYCLE_TEST_USER=postgres -e CYCLE_TEST_PASSWORD=postgres \
		php-swoole vendor/bin/phpunit --filter '$(SERVER_DB_FILTER)'

test-postgres-swow: ## Run the server-database tests against PostgreSQL under Swow
	$(DOCKER_COMPOSE) up -d --wait postgres
	$(RUN) $(CONN_SRC) -e CYCLE_TEST_DRIVER=pgsql -e CYCLE_TEST_HOST=postgres -e CYCLE_TEST_PORT=5432 \
		-e CYCLE_TEST_DATABASE=cycle -e CYCLE_TEST_USER=postgres -e CYCLE_TEST_PASSWORD=postgres \
		php-swow vendor/bin/phpunit --filter '$(SERVER_DB_FILTER)'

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
