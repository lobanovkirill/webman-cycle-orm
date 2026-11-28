DOCKER_COMPOSE := docker compose
PHP := $(DOCKER_COMPOSE) run --rm --no-deps php

.PHONY: install test test-unit test-functional test-integration stan sh build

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
