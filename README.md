# SportCart — сервис расчёта корзины на Yii2

Тестовое задание: API считает корзину магазина спортивного питания и мерча.
Сервис возвращает цены по строкам, итог, доставку, подарок и разбивку оплаты
между двумя юрлицами. Каталог и правила лежат в JSON.

Проект сделан на **Yii2 2.0.55** и **PHP 8.5**. Есть демонстрационная страница
корзины на Vue 3.

## Стек

- PHP 8.5 (Yii2 2.0.55 требует PHP >= 8.3);
- Yii2 2.0.55, Composer, PSR-4;
- PHPUnit 12.5;
- Vue 3 (локальный production-билд, Node.js для запуска не нужен).

## Быстрый старт

### Docker (рекомендуется)

Нужны Docker и Docker Compose. PHP и Composer внутри контейнера.

```bash
cp .env.example .env
make up
```

Откройте [http://127.0.0.1:8080](http://127.0.0.1:8080) — это страница корзины.
API доступно по тем же адресам:

```bash
curl http://127.0.0.1:8080/api/health
```

Основные команды:

```bash
make up        # собрать и запустить app + nginx, дождаться healthcheck
make down      # остановить контейнеры
make restart   # перезапустить
make logs        # смотреть логи app + nginx
make logs-app    # смотреть runtime/logs/app.log
make logs-xdebug # смотреть runtime/logs/xdebug.log
make shell       # зайти в контейнер app
make test      # запустить PHPUnit
make install   # composer install внутри контейнера
make clean     # остановить и удалить volumes (vendor, runtime, cache)
```

Порт по умолчанию — `8080`, меняется в `.env`:

```dotenv
WEB_PORT=8080
COOKIE_VALIDATION_KEY=change-me-in-local-env
```

Composer-зависимости ставятся в образ при сборке, а при первом запуске быстро
копируются в volume `vendor`. Поэтому `make up` не ждёт `composer install` при
каждом старте. Код проекта смонтирован в контейнер, изменения подхватываются без
пересборки.

### Локально, без Docker

Нужны PHP 8.3+ и Composer. Проверялось на PHP 8.5.4 локально и PHP 8.5.13
в Docker-образе.

```bash
composer install
composer serve
```

Запуск тестов:

```bash
composer test
# или
./vendor/bin/phpunit
```

`composer serve` запускает встроенный PHP-сервер с `web/router.php`: существующие
файлы отдаются как статика, остальные запросы идут в `web/index.php`.
Для Apache/Nginx нужен rewrite на `web/index.php`; примеры лежат в `web/.htaccess`
и `docker/nginx/default.conf`.

## Структура

```text
compose.yaml            Docker Compose: app (PHP-FPM) + web (Nginx)
Makefile                make up / down / test / logs / shell
docker/
  php/Dockerfile        PHP 8.5 FPM + Composer
  php/entrypoint.sh     подготовка vendor и прав на runtime
  php/php.ini           настройки PHP
  php/xdebug.ini        Xdebug: порт 9003, host.docker.internal
  nginx/default.conf    Nginx + fastcgi на app:9000
config/
  web.php               конфигурация Yii2-приложения
  console.php           конфигурация консольного приложения
  params.php            пути к каталогу и правилам
  catalog.json          каталог: юрлица, категории, товары, промокоды
  rules.json            скидка покупателя, пороги, доставка, подарок
controllers/
  BaseApiController.php общий JSON-контроллер, CSRF отключён
  CartController.php    API расчёта, каталога и health
  SiteController.php    демо-страница и обработка ошибок
models/
  CalculateCartForm.php Yii2-модель запроса и валидация
components/
  StoreComponent.php    ленивая загрузка каталога и калькулятора
src/
  Domain/               доменная модель: каталог, корзина, скидки, платежи
  Infrastructure/       загрузка и валидация JSON
  Application/          presenter каталога для API
views/
  layouts/main.php      layout Yii2
  site/index.php        разметка Vue-страницы
  site/error.php        HTML-страница ошибки
web/
  index.php             front controller
  router.php            router для встроенного PHP-сервера
  assets/               CSS, JS и локальный Vue 3
tests/
  Unit/                 правила расчёта
  Feature/              контроллер Yii2 и JSON API
requests/               примеры запросов и ответа
```

### Как устроено

- `CalculateCartForm` — Yii2-модель: валидирует JSON-поля, приводит их к
  `CartCommand` и возвращает ошибки в едином формате.
- `CartController` — тонкий контроллер: проверяет HTTP-метод, разбирает
  `customer.registered`, вызывает `CartCalculator`, отдаёт JSON.
- `StoreComponent` — Yii2-компонент, который один раз за запрос загружает
  каталог и правила и создаёт калькулятор.
- `CartCalculator` не зависит от Yii2: его можно использовать в консольной
  команде, очереди или другом фреймворке.
- `SiteController::actionError` отдаёт JSON для `/api/*` и HTML для остальных
  страниц.

### Docker-устройство

- `app` — PHP 8.5 FPM, Composer, PHPUnit. Код монтируется из рабочей папки.
- `web` — Nginx, проксирует PHP в `app:9000`, отдаёт статику из `web/assets`.
- `vendor`, `runtime`, `composer-cache` — named volumes. Поэтому `vendor`
  переживает перезапуски, а `make clean` удаляет его вместе с остальными
  volume'ами.
- `make up` использует `docker compose up --wait`: Make вернётся, когда
  healthcheck PHP-FPM станет зелёным.
- `make test` запускает одноразовый контейнер через `docker compose run --rm`,
  не поднимая Nginx.

### Отладка Xdebug

В образ установлен Xdebug 3. Настройки — `docker/php/xdebug.ini`:

- порт `9003`;
- `client_host=host.docker.internal` (в `compose.yaml` добавлен
  `extra_hosts: host.docker.internal:host-gateway`, поэтому работает и на Linux);
- `start_with_request=yes` — отладчик подключается на каждом запросе;
- `idekey=PHPSTORM`;
- лог: `runtime/logs/xdebug.log`, смотреть через `make logs-xdebug`.

#### PhpStorm

1. `Settings → PHP → Debug`: Xdebug, порт `9003`, включить
   «Can accept external connections».
2. Нажать «Start Listening for PHP Debug Connections».
3. `Settings → PHP → Servers` → `+`:
   - **Name**: `sport-cart` (должно совпадать с `PHP_IDE_CONFIG` в `compose.yaml`);
   - **Host**: `localhost`;
   - **Port**: `8080`;
   - **Debugger**: `Xdebug`;
   - включить **Use path mappings**;
   - **Project files**: корень проекта `sport-cart-yii2`;
   - **Absolute path on the server**: `/var/www/html`.
4. Поставить breakpoint в `controllers/CartController.php` или
   `src/Domain/Pricing/CartCalculator.php` и открыть страницу.

В `compose.yaml` уже передаётся:

```yaml
PHP_IDE_CONFIG: "serverName=sport-cart"
```

Если переименуете сервер в PhpStorm, поменяйте `serverName` в `compose.yaml`
или в `.env`, иначе PhpStorm не применит path mapping.

#### VS Code

Установить расширение `xdebug.php-debug` и добавить `.vscode/launch.json`:

```json
{
  "version": "0.2.0",
  "configurations": [
    {
      "name": "Listen for Xdebug",
      "type": "php",
      "request": "launch",
      "port": 9003,
      "pathMappings": {
        "/var/www/html": "${workspaceFolder}"
      }
    }
  ]
}
```

#### Если отладка не нужна

В `.env`:

```dotenv
XDEBUG_MODE=off
```

Затем `make up`. Так PHP не будет пытаться подключиться к IDE на каждом
запросе. `make test`, `make install` и `make composer` уже запускаются с
`XDEBUG_MODE=off`, чтобы CLI-команды не тормозили.

Если нужен режим «только по триггеру», замените в `docker/php/xdebug.ini`
`xdebug.start_with_request = yes` на `trigger`, пересоберите образ и включите
отладку через браузерное расширение или параметр `?XDEBUG_TRIGGER=1`.
Для API-запросов из Vue удобнее оставить `yes`.

## API

### `POST /api/cart/calculate`

Тело запроса — JSON-объект:

| Поле | Тип | Обязательно | Описание |
| --- | --- | --- | --- |
| `customer.registered` | boolean | нет | Зарегистрированный покупатель, по умолчанию `false`. |
| `items` | array | да | Непустой массив строк корзины, максимум 50 строк. |
| `items[].product_id` | string | да | ID товара из каталога. |
| `items[].quantity` | integer | да | Количество от 1 до 99. |
| `promo_code` | string / null | нет | Промокод, регистр не важен. |
| `delivery` | `"standard"` / `"express"` | нет | По умолчанию `standard`. |
| `now` | string / null | нет | Дата расчёта ISO 8601 или `YYYY-MM-DD`. Нужна для демо и тестов; без неё берётся текущее время Москвы. |

Пример:

```bash
curl -X POST http://127.0.0.1:8080/api/cart/calculate \
  -H 'Content-Type: application/json' \
  -d '{
    "customer": {"registered": true},
    "items": [
      {"product_id": "whey-90", "quantity": 2},
      {"product_id": "tshirt-sport", "quantity": 1}
    ],
    "promo_code": "SPORT10",
    "delivery": "express",
    "now": "2026-12-15T12:00:00+03:00"
  }'
```

Полный ответ этого запроса лежит в [`requests/example-response.json`](requests/example-response.json).
Коротко:

```json
{
  "currency": "RUB",
  "calculated_at": "2026-12-15T12:00:00+03:00",
  "lines": [
    {
      "product_id": "whey-90",
      "quantity": 2,
      "unit_price": 3500,
      "base_amount": 7000,
      "discounts": [
        {"source": "category", "id": "sports-nutrition", "percent": 10},
        {"source": "registered", "id": "registered", "percent": 5},
        {"source": "promo_code", "id": "SPORT10", "percent": 10}
      ],
      "discount_percent": 25,
      "discount_amount": 1750,
      "total": 5250,
      "seller": {"id": "le-1", "name": "ООО «СпортПит»"}
    }
  ],
  "summary": {
    "base_subtotal": 9500,
    "discount_total": 2125,
    "subtotal": 7375,
    "delivery": {
      "type": "express",
      "title": "Экспресс-доставка",
      "price": 700,
      "cost": 700,
      "free": false,
      "reason": "express_always_paid"
    },
    "gift": {
      "product_id": "gift-bar",
      "name": "Подарок: протеиновый батончик",
      "quantity": 1,
      "price": 0
    },
    "total": 8075
  },
  "promo_code": {
    "code": "SPORT10",
    "percent": 10,
    "discount_amount": 950
  },
  "payments": [
    {
      "legal_entity": {"id": "le-1", "name": "ООО «СпортПит»"},
      "goods_total": 5250,
      "delivery": 498,
      "amount": 5748
    },
    {
      "legal_entity": {"id": "le-2", "name": "ИП «Мерч»"},
      "goods_total": 2125,
      "delivery": 202,
      "amount": 2327
    }
  ]
}
```

### `GET /api/catalog`

Отдаёт товары, категории, промокоды, юрлица и правила для демо-страницы.
Показывает только товары, доступные к продаже.

### `GET /api/health`

Проверка живости: `{"status":"ok","time":"..."}`.

### Ошибки

Ошибки возвращаются в едином виде:

```json
{
  "error": {
    "code": "PROMO_CODE_MIN_ORDER_NOT_REACHED",
    "message": "Для промокода «SPORT10» нужна сумма заказа не меньше 3000 ₽, сейчас 2975 ₽.",
    "details": {
      "promo_code": "SPORT10",
      "required": 3000,
      "actual": 2975
    }
  }
}
```

| HTTP | Код | Когда |
| --- | --- | --- |
| 400 | `INVALID_JSON` | Пустое тело или синтаксическая ошибка JSON. |
| 404 | `NOT_FOUND` | Неизвестный маршрут. |
| 405 | `METHOD_NOT_ALLOWED` | Неподходящий HTTP-метод, в ответе есть `Allow`. |
| 422 | `VALIDATION_ERROR` | Неверные поля запроса. |
| 422 | `CART_EMPTY` | Пустая корзина. |
| 422 | `PRODUCT_NOT_FOUND` | Товара нет в каталоге. |
| 422 | `PRODUCT_NOT_SELLABLE` | Товар-подарок пытаются добавить в корзину. |
| 422 | `PROMO_CODE_NOT_FOUND` | Промокода нет. |
| 422 | `PROMO_CODE_NOT_ACTIVE` | Промокод просрочен или ещё не начал действовать. |
| 422 | `PROMO_CODE_MIN_ORDER_NOT_REACHED` | Не достигнута минимальная сумма для промокода. |
| 500 | `HTTP_500` | Непредвиденная ошибка; подробности пишутся в `runtime/logs/app.log`. |

## Что придумано в каталоге

Два юрлица:

- `le-1` — ООО «СпортПит» (спортпит);
- `le-2` — ИП «Мерч» (мерч).

Товары:

| ID | Название | Цена | Категории | Продавец |
| --- | --- | ---: | --- | --- |
| `whey-90` | Whey Protein 90, 900 г | 3500 ₽ | `protein` | `le-1` |
| `whey-iso` | Whey Isolate, 900 г | 4200 ₽ | `protein`, `protein-sale`, `clearance` | `le-1` |
| `creatine-300` | Creatine Monohydrate, 300 г | 1500 ₽ | `creatine` | `le-1` |
| `bcaa-211` | BCAA 2:1:1, 250 г | 2200 ₽ | `sports-nutrition` | `le-1` |
| `shaker-700` | Шейкер SportCart, 700 мл | 900 ₽ | `shakers` | `le-2` |
| `tshirt-sport` | Футболка SportCart | 2500 ₽ | `apparel` | `le-2` |
| `gift-bar` | Подарок: протеиновый батончик | 0 ₽ | — | `le-1` |

Акции категорий:

- `sports-nutrition` — 10% на всю ветку, включая `protein`;
- `protein-sale` — 15%;
- `creatine` — 5%;
- `shakers` — 20%, но категория скрыта, поэтому акция не действует;
- `clearance` — 50%, категория тоже скрыта.

Промокоды:

| Код | Скидка | Срок | Минимальная сумма |
| --- | ---: | --- | ---: |
| `SPORT10` | 10% | 01.01.2026–31.12.2027 | 3000 ₽ |
| `NEWYEAR15` | 15% | 01.12.2026–15.01.2027 | 5000 ₽ |
| `BIG5` | 5% | 01.01.2026–31.12.2027 | 10000 ₽ |
| `EXPIRED20` | 20% | 01.01.2025–31.12.2025 | — |

