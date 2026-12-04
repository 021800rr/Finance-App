.DEFAULT_GOAL := help

DB_CONTAINER=postgres
DB_NAME=finance
DB_USER=finance

APP_HOST=localhost
APP_PORT=8081
APP_USER_EMAIL=twoj@email.pl
APP_USER_PASSWORD=haslo123

PHP = docker compose exec php
FRONT = docker compose exec front

## ========================
## 🆘 Help
## ========================
help:
	@echo ""
	@echo "Available commands:"
	@echo ""
	@echo "  make build           - build and start the containers (up -d --build)"
	@echo "  make up              - start the containers (up -d)"
	@echo "  make down            - stop the containers"
	@echo "  make restart         - restart the containers (down && build)"
	@echo "  make pull            - pull the newest base images (PHP security patches) and rebuild"
	@echo ""
	@echo "  make install         - composer install"
	@echo "  make cache-clear     - clear the Symfony cache"
	@echo ""
	@echo "  make migrate         - run the migrations"
	@echo "  make db-reset        - drop + create + migrate"
	@echo "  make fixtures        - load the fixtures"
	@echo "  make demo-data       - replace the CHF rates and gold prices with demo data that follows NBP (dev)"
	@echo ""
	@echo "  make user            - create default user $(APP_USER_EMAIL)/$(APP_USER_PASSWORD)"
	@echo "  make token           - generate a JWT for the API for default user $(APP_USER_EMAIL)/$(APP_USER_PASSWORD)"
	@echo ""
	@echo "  make test            - full test suite (phpunit, phpstan, php-cs-fixer) on a clean database"
	@echo "  make coverage        - test coverage of the backend and React: summary + HTML reports"
	@echo "  make phpstan         - phpstan"
	@echo "  make php-cs-fixer    - php-cs-fixer"
	@echo ""
	@echo "  make diff-dry        - SQL needed to sync the database with the entities (dry run)"
	@echo "  make diff            - generate a Doctrine migration"
	@echo ""
	@echo "  make logs            - nginx + php logs"
	@echo "  make shell           - shell in the PHP container"
	@echo ""
	@echo "  make db-dump         - dump the database to a file"
	@echo "  make db-restore      - restore the database from the dump"
	@echo ""

## ========================
## 🐳 Docker
## ========================
build:
	docker compose up -d --build

up:
	docker compose up -d

down:
	docker compose down

restart:
	$(MAKE) down
	$(MAKE) build

# Fetches the newest php:8.5-fpm patch release (security fixes) instead of reusing the cached base image.
pull:
	docker compose build --pull

logs:
	docker compose logs -f php nginx

## ========================
## 🐚 Shell
## ========================
shell:
	$(PHP) bash

## ========================
## 📦 Symfony / Composer
## ========================
install:
	$(PHP) composer install
	$(PHP) env JWT_PASSPHRASE= php bin/console lexik:jwt:generate-keypair --skip-if-exists --no-interaction

cache-clear:
	$(PHP) php bin/console cache:clear

## ========================
## 🗄️ Doctrine
## ========================
diff-dry:
	$(PHP) php bin/console doctrine:schema:update --dump-sql

diff:
	$(PHP) php bin/console doctrine:migrations:diff

migrate:
	$(PHP) php bin/console doctrine:migrations:migrate --no-interaction

db-reset:
	$(PHP) php bin/console doctrine:database:drop --force
	$(PHP) php bin/console doctrine:database:create
	$(MAKE) migrate

fixtures:
	$(PHP) php bin/console doctrine:fixtures:load --no-interaction

demo-data:
	$(PHP) php bin/console app:demo-data

user:
	$(PHP) php bin/console app:create-user '$(APP_USER_EMAIL)' '$(APP_USER_PASSWORD)'

token:
	curl -X POST http://$(APP_HOST):$(APP_PORT)/api/login_check \
    -H "Content-Type: application/json" \
    -d '{"email": "$(APP_USER_EMAIL)", "password": "$(APP_USER_PASSWORD)"}'
	@echo

## ========================
## 💾 Database backup
## ========================
db-dump:
	docker compose exec $(DB_CONTAINER) \
		pg_dump -U $(DB_USER) $(DB_NAME) > docker/postgres/backup.sql

db-restore:
	docker compose exec -T $(DB_CONTAINER) \
		psql -U $(DB_USER) $(DB_NAME) < docker/postgres/backup.sql

## ========================
## tests
## ========================
TEST_PATH ?=

# A clean test database with the fixtures, for test and coverage.
test-db:
	$(PHP) php bin/console cache:clear -n --env=test
	$(PHP) php bin/console doctrine:database:drop --force --if-exists --env=test
	$(PHP) php bin/console doctrine:database:create --env=test
	$(PHP) php bin/console doctrine:migrations:migrate -n --env=test
	$(PHP) php bin/console doctrine:fixtures:load -n --env=test
	$(PHP) php bin/console cache:clear -n --env=test

test: test-db
	$(PHP) vendor/bin/phpunit --colors=always --only-summary-for-coverage-text tests/$(TEST_PATH)
	$(MAKE) phpstan
	$(MAKE) php-cs-fixer
	$(FRONT) npm test
	$(PHP) php -r 'echo date("H:i"), PHP_EOL;'

# Which code the tests run: a summary in the terminal and HTML reports. Xdebug measures the backend in its coverage
# mode for this run only (it debugs otherwise), so the PHP tests take a few times longer than in make test.
coverage: test-db
	$(PHP) env XDEBUG_MODE=coverage vendor/bin/phpunit --colors=always \
		--coverage-html var/coverage --coverage-text --only-summary-for-coverage-text
	$(FRONT) npm run coverage
	@echo ""
	@echo "Reports: backend/var/coverage/index.html (backend), frontend/coverage/index.html (React)"

phpstan:
	$(PHP) vendor/bin/phpstan analyse --memory-limit 1G

php-cs-fixer:
	$(PHP) vendor/bin/php-cs-fixer fix

.PHONY: symfony
symfony:
	$(MAKE) build      # build and start the containers (up -d --build)
	$(MAKE) install    # composer install
	$(MAKE) migrate    # run the migrations
	$(MAKE) fixtures   # load the fixtures
	$(MAKE) test       # full test suite (phpunit, phpstan, php-cs-fixer) on a clean database
	$(MAKE) user       # create default user $(APP_USER_EMAIL)/$(APP_USER_PASSWORD)
	$(MAKE) token      # generate a JWT for the API for default user $(APP_USER_EMAIL)/$(APP_USER_PASSWORD)
	$(MAKE) demo-data  # replace the CHF rates and gold prices with demo data that follows NBP
