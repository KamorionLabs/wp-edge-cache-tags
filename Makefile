# Every target runs through Docker: no local PHP or Composer needed.
PHP_VERSION ?= 8.3
export PHP_VERSION
DEV := bin/dev

.PHONY: help image install lint phpcs phpcbf phpstan test-unit test-integration test check clean

help:
	@echo "make install | lint | phpcs | phpcbf | phpstan | test-unit | test-integration | test | check"
	@echo "PHP_VERSION=8.1 make test-unit   # other PHP version"

image:
	docker build --build-arg PHP_VERSION=$(PHP_VERSION) -t edge-cache-tags-dev:$(PHP_VERSION) -f docker/Dockerfile docker

install:
	$(DEV) composer install --no-interaction --no-progress

lint:
	$(DEV) composer lint

phpcs:
	$(DEV) vendor/bin/phpcs

phpcbf:
	$(DEV) vendor/bin/phpcbf || true

phpstan:
	$(DEV) vendor/bin/phpstan analyse --memory-limit=1G --no-progress

test-unit:
	$(DEV) vendor/bin/phpunit -c phpunit.xml.dist

test-integration:
	bin/integration

test: test-unit test-integration

check: lint phpcs phpstan test

clean:
	rm -rf .phpunit.result.cache .phpunit.cache
	docker volume rm edge-cache-tags-vendor-$(PHP_VERSION) 2>/dev/null || true
