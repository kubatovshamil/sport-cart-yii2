SHELL := /bin/sh

.PHONY: up down restart build ps logs logs-app logs-xdebug shell test composer install clean help

help:
	@echo "SportCart (Yii2) Docker commands:"
	@echo "  make up        build and start app + nginx"
	@echo "  make down      stop containers"
	@echo "  make restart   restart containers"
	@echo "  make build     rebuild images"
	@echo "  make ps        show container status"
	@echo "  make logs      follow app and nginx logs"
	@echo "  make logs-app  follow Yii2 application log"
	@echo "  make logs-xdebug follow Xdebug log"
	@echo "  make shell     open a shell in the app container"
	@echo "  make test      run PHPUnit"
	@echo "  make install   run composer install"
	@echo "  make composer ARGS='...'  run an arbitrary composer command"
	@echo "  make clean     stop containers and remove volumes (vendor, runtime, cache)"

up:
	docker compose up -d --build --wait

down:
	docker compose down

restart:
	docker compose restart

build:
	docker compose build

ps:
	docker compose ps

logs:
	docker compose logs -f --tail=200

logs-app:
	docker compose exec app tail -f runtime/logs/app.log

logs-xdebug:
	docker compose exec app tail -f runtime/logs/xdebug.log

shell:
	docker compose exec app sh

test: build
	docker compose run --rm --no-deps -e XDEBUG_MODE=off app ./vendor/bin/phpunit

install: build
	docker compose run --rm --no-deps -e XDEBUG_MODE=off app composer install --no-interaction

composer: build
	docker compose run --rm --no-deps -e XDEBUG_MODE=off app composer $(ARGS)

clean:
	docker compose down -v
