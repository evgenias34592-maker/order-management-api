# Order Management API

REST API для управления заказами интернет-магазина автозапчастей.  
Стек: **PHP 8.4, Laravel 12, MySQL 8.4, Redis 7, Nginx, Docker**.

---

## Быстрый старт

### 1. Клонировать и настроить окружение

```bash
cp .env.example .env
```

Отредактируйте `.env` при необходимости (пароли БД, APP_KEY и т.д.).

### 2. Поднять контейнеры

```bash
docker compose up -d --build
```

Контейнеры: **app** (php-fpm 8.4), **nginx** (порт 8080), **mysql** (порт 3307), **redis** (порт 6380), **queue** (воркер очередей).

### 3. Сгенерировать ключ и накатить миграции

```bash
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
```

Сидер создаёт 50 товаров (по 10 в каждой из 5 категорий: engine, brakes, suspension, electrical, body) и 10 клиентов.

### 4. Проверить, что API работает

```bash
curl http://localhost:8080/api/v1/products
```

---

## Запуск очереди

Воркер стартует автоматически в контейнере **queue**. Для ручного запуска внутри контейнера:

```bash
docker compose exec app php artisan queue:work redis --queue=exports,default --tries=3
```

---

## Запуск тестов

Тесты работают с SQLite in-memory — внешние сервисы не нужны.

```bash
docker compose exec app php artisan test
```

---

## API Reference

Полная спецификация: [`openapi.yaml`](./openapi.yaml).

| Метод  | URL                        | Описание                          |
|--------|----------------------------|-----------------------------------|
| GET    | /api/v1/products           | Список товаров с фильтрацией      |
| POST   | /api/v1/orders             | Создать заказ                     |
| GET    | /api/v1/orders             | Список заказов с фильтрами        |
| GET    | /api/v1/orders/{id}        | Детали заказа                     |
| PATCH  | /api/v1/orders/{id}/status | Сменить статус                    |

### GET /products — параметры

| Параметр | Тип    | Описание                                                          |
|----------|--------|-------------------------------------------------------------------|
| category | string | Фильтр: engine, brakes, suspension, electrical, body              |
| search   | string | Поиск по name или sku                                             |
| per_page | int    | Размер страницы (по умолчанию 15, максимум 100)                   |

### GET /orders — параметры

| Параметр    | Тип    | Описание                      |
|-------------|--------|-------------------------------|
| status      | string | Фильтр по статусу             |
| customer_id | int    | Фильтр по клиенту             |
| date_from   | date   | Начало диапазона (YYYY-MM-DD) |
| date_to     | date   | Конец диапазона (YYYY-MM-DD)  |

### Пример создания заказа

```bash
curl -X POST http://localhost:8080/api/v1/orders \
  -H "Content-Type: application/json" \
  -d '{
    "customer_id": 1,
    "items": [
      {"product_id": 1, "quantity": 2},
      {"product_id": 5, "quantity": 1}
    ]
  }'
```

### Пример смены статуса

```bash
curl -X PATCH http://localhost:8080/api/v1/orders/1/status \
  -H "Content-Type: application/json" \
  -d '{"status": "confirmed"}'
```

---

## Машина состояний заказов

```
new → confirmed → processing → shipped → completed
 ↓         ↓
cancelled cancelled
```

---

## Архитектурные решения

### Service Layer

`OrderService` инкапсулирует бизнес-логику создания заказа и смены статуса. Контроллеры тонкие: принимают HTTP-запрос, валидируют через Form Request, отдают в сервис DTO, возвращают Resource.

### DTO

`CreateOrderDTO` и `OrderItemDTO` — immutable `readonly`-классы PHP 8.2+. Обеспечивают четкую границу между HTTP-слоем и бизнес-логикой, не допуская утечек `Request` в сервис.

### Транзакция при создании заказа

`OrderService::create()` выполняет всё в `DB::transaction()`. Строки продуктов блокируются через `lockForUpdate()` — это предотвращает race condition при параллельных запросах на один товар. Если остаток недостаточен — `ValidationException`, транзакция откатывается, stock не меняется.

### Event → Listener → Job

При переходе в статус `confirmed`:
1. `OrderService::updateStatus()` диспатчит `OrderStatusChanged`.
2. `HandleOrderConfirmed` слушает событие, создаёт запись `order_exports` и ставит `ExportOrderJob` в Redis-очередь `exports`.
3. `ExportOrderJob` вызывает `Http::post()` на внешний URL (из `services.order_export.url`), обновляет запись экспорта. 3 попытки с backoff 10с. После исчерпания — `failed()` помечает статус `failed`.

### Кеширование товаров через Redis

`ProductController::index()` кеширует ответ в Redis с тегом `products`. Ключ — MD5-хэш параметров запроса, TTL 1 час. `ProductSeeder` сбрасывает кеш через `Cache::tags('products')->flush()` после наполнения данными.

### Отсутствие N+1

`GET /orders` и `GET /orders/{id}` используют `with(['customer', 'items.product'])`. Ресурсы применяют `whenLoaded()` для безопасного доступа к отношениям.

### Rate Limiting

`POST /orders` ограничен 10 запросами в минуту по IP. Конфигурируется в `AppServiceProvider::boot()`, применяется middleware `throttle:orders` в маршрутах.

### order_exports

Таблица отслеживает каждую попытку экспорта: `pending → success / failed`, счётчик попыток, HTTP-код ответа внешней системы, время успешного экспорта. Позволяет диагностировать проблемы интеграции без логов.
