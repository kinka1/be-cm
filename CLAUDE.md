# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

`be-cm` — Laravel 12 / PHP 8.2+ JSON API backend for **Calon Mantu**, a multi-store F&B POS + inventory system. There is no server-rendered UI; every consumer is a mobile/web client hitting `/api/*` with Sanctum bearer tokens. The Vite/Tailwind setup is Laravel skeleton leftovers and is not used by the API.

Deeper docs (Indonesian) live in `docs/`: `CONTEXT.md` (domain, actors, glossary, environments), `CONSTRAINTS.md` (technical constraints `TC-xx`, business invariants `INV-xx`, ranked known risks `RISK-xx`; read it before touching auth, store scoping, payments, stock, or status transitions), and `SYSTEM_DESIGN.md` (architecture, ERD, sequence/state diagrams, roadmap).

## Commands

```bash
composer setup                    # install, .env, key, migrate, npm build (first run)
php artisan serve                 # API on :8000
composer dev                      # serve + queue:listen + pail (logs) + vite, concurrently
composer test                     # config:clear then artisan test
php -d extension=pdo_sqlite vendor/bin/phpunit   # local php.ini lacks pdo_sqlite; this runs the suite without editing it
php artisan test --filter=test_double_checkout_same_key_creates_one_order_and_retry_returns_same_order
php artisan test tests/Feature/PosCheckoutSafetyTest.php
vendor/bin/pint                   # formatter (Laravel preset)
php artisan migrate --seed        # RoleSeeder + DemoDataSeeder
php artisan db:seed --class=CalonMantuMenuSeeder   # real menu data; also JeruChaSeeder, UpsizeModifierSeeder
php artisan l5-swagger:generate   # regenerate storage/api-docs/api-docs.json; UI at /api/documentation
php artisan queue:work            # QUEUE_CONNECTION=database
```

Local dev runs on **MySQL** (`DB_CONNECTION=mysql`, database `calon_mantu`); tests run on **in-memory SQLite** (see `phpunit.xml`). That split matters — see "Database triggers" below.

## Architecture

### Request shape

Every endpoint returns the same envelope, and the wording is Indonesian:

```json
{ "status": "sukses" | "gagal", "message": "ok", "data": null }
```

Failures are produced centrally: `bootstrap/app.php` renders `ValidationException`, `AuthenticationException` (401) and any `HttpExceptionInterface` into that envelope for `api/*` requests. There is no `login` route, so `bootstrap/app.php` also sets `redirectGuestsTo(fn () => null)`: without it, a guest request without `Accept: application/json` crashed with `Route [login] not defined` (500); `tests/Feature/ApiAuthenticationTest.php` pins this. Controllers therefore just `throw ValidationException::withMessages([...])` (services do the same) instead of hand-building error responses. Validation messages shown to users are written in Indonesian. A 422 carries only the **first** validation message (no `(and N more errors)` suffix), and because Laravel's default messages are English (`APP_LOCALE=en`, no `lang/` folder), `PosSyncRequest::messages()` covers every rule of that request, while sync handler payload rules get their messages from `ValidatesSyncPayload::MESSAGES`, which `test_invalid_payload_messages_are_in_indonesian` pins — add an entry there when a handler gains a new rule.

Routes are grouped in `routes/api.php` by auth posture: `auth/*` and `public/*` are open, `pos/qr-orders` and `pos/tables/{qr_code}/menu` are open (customer QR flow), `payments/*/webhook` are open (gateway callbacks), everything else sits under `auth:sanctum`.

### Multi-store scoping

This is the single most invasive cross-cutting concern. `EnsureStoreAccess` (appended to the `api` middleware group in `bootstrap/app.php`) runs on every API request:

- Employees with role `admin` bypass all checks.
- Otherwise the user's `employee_store` pivot (`User::accessibleStores()`) defines allowed stores; no access at all → 403.
- If the request carries no `store_id`, the middleware **injects** `$user->current_store_id` into the request. Controllers can rely on `$request->integer('store_id')` being populated.
- A `store_id` (from input, a `{store}` route param, or any bound model with a `store_id`) outside the allowed set → 403.

Almost every domain table has `store_id`; queries and uniqueness rules are scoped by it (e.g. category names are unique per store via `Rule::unique(...)->where('store_id', ...)`). When adding a table or endpoint, carry `store_id` through.

`GET /api/me/stores` and `POST /api/me/current-store` let a client switch the active store.

### Domain flow: orders

Four ways an order is created. The first three converge on the same totals/stock services; offline sync (4) trusts tablet prices and shares only `StockDeductionService`:

1. **Cashier checkout** — `CartController` (named carts `pos/carts/*`, or the per-user current cart `pos/cart/*`) → `CreateCashierOrderService`. Requires an **open `CashierSession`** for that store+employee (locked `FOR UPDATE`); paid immediately, `order_status = preparing`.
2. **Customer QR** — `POST /api/pos/qr-orders` → `CreateQrOrderService`. Resolves the table by `qr_code`, creates a pending QRIS payment via the configured gateway, `payment_status = pending`.
3. **Direct cashier order** — `POST /api/pos/cashier-orders` → same `CreateCashierOrderService`.
4. **Offline tablet sync** — `POST /api/pos/sync` → `app/Services/Pos/Sync/PosSyncService` + one handler per entry type. Accepts tablet prices (flags `orders.price_mismatch`), deducts stock without availability checks, idempotent per `local_id` via `pos_sync_entries`. Contract: `POS_OFFLINE_SYNC_API.md`; tests: `tests/Feature/PosSyncTest.php`.

Shared services in `app/Services/Pos/`:

- `OrderTotalService::calculate()` — the single source of pricing. Loads products **scoped to the store**, applies per-item modifiers (`price_delta * modifier_qty * item_qty`), returns `subtotal / discount / payment_fee / total_amount / details`. Discount is clamped to subtotal.
- `StockAvailabilityService::validate()` — expands each item through `recipes` (menu product → ingredient products); products without a recipe consume themselves. Returns `[bool, ?string]`.
- `StockDeductionService::deduct()` — writes `stock_transactions` rows of type `out` (again expanding recipes). It does **not** touch `products.current_stock` directly.

Order creation always happens inside `DB::transaction`.

### Idempotent checkout

`idempotency_key` is **required** on both cart checkout endpoints (`pos/carts/{cart}/checkout`, `pos/cart/checkout`); the direct `pos/cashier-orders` endpoint has no idempotency. `CartController::checkoutWithIdempotency()` locks the cart row and a `checkout_requests` row, stores a `request_hash` of the payload, and:

- same key + same payload, already succeeded → returns the existing order with **200** (not 201);
- same key + different payload → `ValidationException`;
- new key → creates the order, marks the cart `checked_out`.

Feature coverage lives in `tests/Feature/PosCheckoutSafetyTest.php` — extend it when touching cart/checkout concurrency.

### Payments

`config('services.qris_gateway')` (env `QRIS_GATEWAY`, currently `xendit`) selects between `MidtransPaymentService`, `BniQrisPaymentService`, and `XenditPaymentService`. Each exposes `createQrisTransaction(Order)` plus its own webhook-signature verification; BNI additionally supports `BNI_QRIS_SIGNATURE_MODE` of `none` (default) / `hmac_sha256` / `rsa_sha256`. Note both Xendit (empty `XENDIT_WEBHOOK_TOKEN`) and BNI (`none`) verification pass every request when unconfigured.

Webhook controllers (`app/Http/Controllers/Api/Payments/`) are single-action, unauthenticated, and verify the gateway's own signature/token. On success, inside a transaction they lock the payment row, mark it paid, then call `StockDeductionService`; only the Xendit handler also calls `ReceiptEmailService` (sends `OrderReceiptMail` when `orders.customer_email` is set). Because stock is deducted at webhook time for QR orders, webhook handlers must stay idempotent.

### Database triggers and views (MySQL only)

`products.current_stock` is maintained by a **MySQL trigger** on `stock_transactions` inserts, and other triggers enforce `order_type` / `payment_method` invariants on `orders`. These migrations early-return on SQLite (`database/migrations/2026_05_25_140533_create_pos_stock_triggers.php`) — but `2026_07_20_000004_…` (`SHOW INDEX`) and `2026_07_31_000001_…` (`ALTER … MODIFY`) use MySQL-only SQL without that guard, so a fresh SQLite migrate fails until they are guarded. Also:

- Under tests (SQLite), `current_stock` does not move on its own — assert on `stock_transactions` rows, or set stock explicitly.
- Never `update` `products.current_stock` in application code as part of a sale; insert a `StockTransaction` instead.
- The `stock_report` view (created in a migration, works on both drivers) backs `StockReportController`.

### Models and naming quirks

- **`CalonMantu` is the dining-table model** (`calon_mantu` table, has `qr_code`, `table_number`). `routes/api.php` binds `Route::model('table', CalonMantu::class)`, so `/api/tables/*` resolves to it. Don't confuse it with `PosCart` or `Order.table_label`.
- `products.product_type` is `menu` or `ingredient`; `recipes` joins a menu product to its ingredient products with `quantity_needed`.
- Modifiers: `pos_modifiers` are attached to categories (`pos_category_modifiers`) and snapshotted onto `pos_cart_item_modifiers` → `order_detail_modifiers` (name + `price_delta` copied at order time so later edits don't rewrite history).
- Auth: a `User` belongs to an `Employee` which belongs to a `Role`; admin checks are `strtolower($user->employee->role->role_name) === 'admin'`.

### API documentation

Swagger/OpenAPI annotations are **not** on controllers — they live centrally in `app/Docs/ApiDocs.php` as PHP 8 attributes on empty stub methods. Add new endpoints there and regenerate. Separately, each feature ships a hand-written Indonesian markdown spec at the repo root (`POS_CHECKOUT_SAFETY_API.md`, `POS_MODIFIERS_PHASE_1_API.md`, `EMPLOYEE_STORE_ACCESS_API.md`, …) that the frontend/mobile team consumes; keep those in sync when changing request/response shapes.

## Deployment

Pushing to `main` triggers `.github/workflows/deploy-backend.yml`: PHP 8.3 build, tarball over SSH to the VPS, atomic symlink release under `/var/www/calon-mantoe.cloud/backend` with shared `.env` and `storage`, `migrate --force`, `config/route/view:cache`, PHP-FPM reload, `queue:restart`, then a health check against `https://api.calon-mantoe.cloud/api/health` with automatic rollback. Because `route:cache` runs in production, prefer controller-only routes in `routes/api.php` — the `health` closure is the one existing exception.
