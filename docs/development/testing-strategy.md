# Testing Strategy (Pest)

> Status: **Design proposal — awaiting review**. No tests have been written.

## 1. Goals

Tests must make the module boundaries executable: a violation should fail CI, not just be caught in review. At the same time, avoid a slow suite dominated by database setup for rules that are pure logic.

Current setup: Pest 4 and `pest-plugin-laravel` are installed; `phpunit.xml` uses in-memory SQLite, array cache/session and sync queue. This is good for fast tests; MySQL-specific behaviour needs a separate CI job later.

## 2. Test layers

```mermaid
flowchart TB
    U["Unit — domain rules<br/>pure PHP, no Laravel"]
    A["Application — use cases<br/>fake ports, no DB"]
    I["Integration — adapters<br/>real DB / fake PSP"]
    F["Feature — HTTP API<br/>Sanctum auth, response shape"]
    B["Boundary + architecture<br/>module isolation"]
    U --> A --> I --> F --> B
```

### 2.1 Unit tests — Domain

**What:** value objects, entity invariants, state machines, discount math, money arithmetic, reservation rules.

**Where:** `modules/{Module}/Tests/Unit/`. Module tests are included through the `Modules` testsuite in `phpunit.xml`.

**Rules:** no Laravel container, no database, no `RefreshDatabase`, no fakes from Laravel. Construct domain objects directly.

Examples:
- `Money::add()` rejects different currencies.
- `Order::transitionTo()` refuses `pending → completed`.
- `StockItem::reserve()` throws `InsufficientStock` when available < requested.
- `Coupon` percentage discount is capped by `max_discount_minor`.
- `Sku` / `Slug` value objects reject empty strings.

### 2.2 Application tests — use cases

**What:** one use case per test class, happy path + each failure branch. Verify which ports were called and with what DTOs.

**How:** fake implementations of the module's ports (plain PHP objects), no DB.

Examples:
- `PlaceOrderTest`: success; insufficient stock → no order saved and reservation released; invalid coupon → no reservation; duplicate idempotency key → returns existing order; payment creation failure → order left `Pending`.
- `AddItemToCartTest`: archived variant rejected; quantity ≤ 0 rejected; existing item quantity incremented (not duplicated).
- `RefundPaymentTest`: amount above captured remainder rejected; PSP failure leaves payment `captured`.
- `RegisterUserTest`: role assigned; `UserRegistered` event recorded.

### 2.3 Integration tests — Infrastructure

**What:** repository/adapter correctness against real infrastructure.

**How:** `RefreshDatabase`, real Eloquent repositories, fakes only for external systems (PSP HTTP client faked). Run against SQLite for speed in local, MySQL in CI.

Examples:
- `EloquentOrderRepositoryTest`: save + find round-trip preserves snapshots; unique order number enforced.
- `EloquentStockRepositoryTest`: concurrent `reserve()` calls (two connections/transactions) never produce negative availability; conditional update returns zero rows when insufficient.
- `StripePaymentGatewayTest`: webhook signature verification, timeout handling, error mapping to domain exceptions.
- `OutboxTest`: event persisted and marked published atomically with aggregate change.

### 2.4 API feature tests — Presentation

**What:** routing, middleware, validation, auth, status codes, response envelope.

**How:** `actingAs($user, 'sanctum')` for customers; admin user with admin role for admin endpoints; assert JSON structure per [architecture-rules.md](../architecture/architecture-rules.md#8-api-response-conventions).

Examples:
- `GET /api/v1/products` returns paginated `data` + `links`/`meta`.
- `POST /api/v1/checkout` requires auth; `422` on bad address; `409` on invalid state transition; `201` on success.
- Admin-only endpoints return `403` for customers.
- Duplicate checkout with same idempotency key returns the same order id.
- Malformed PSP webhook returns `400`; replayed event returns `200` without duplicate side effects.

### 2.5 Module boundary & architecture tests

This is the distinctive part of the strategy. Use Pest's `arch()` to enforce the rules automatically.

Illustrative patterns (tune exact globs when namespaces exist):

```php
arch('domain is plain PHP')
    ->expect('Modules\*\Domain')
    ->not->toUse(['Illuminate\*', 'Laravel\*', 'Illuminate\Database\Eloquent\*']);

arch('domain does not depend on application or infrastructure')
    ->expect('Modules\*\Domain')
    ->not->toUse(['Modules\*\Application', 'Modules\*\Infrastructure']);

arch('controllers do not use infrastructure directly')
    ->expect('Modules\*\Presentation\Http\Controllers\*')
    ->not->toUse('Modules\*\Infrastructure\*');

arch('modules do not import other modules internals')
    ->expect('Modules\Catalog\*')
    ->not->toUse(['Modules\Ordering\*', 'Modules\Inventory\*', 'Modules\Payments\*']);

arch('use cases are final and single-purpose')
    ->expect('Modules\*\Application\*')
    ->toBeFinal();

arch('no raw queries outside infrastructure')
    ->expect(['DB', 'Illuminate\Support\Facades\DB'])
    ->not->toBeUsedIn('Modules\*\Domain');

arch('no env/config reads in domain')
    ->expect(['env', 'config'])
    ->not->toBeUsedIn(['Modules\*\Domain', 'Modules\*\Application']);
```

Additional boundary tests (behavioural, not just structural):

- A Catalog test asserts that no class outside `Modules\Catalog` can call `CatalogRepository` — enforced by keeping the interface in `Application` and the implementation bound only in the module provider.
- A test that each table in `information_schema` belongs to a documented owner (a small inventory test of the ownership table).

## 3. Test data

- Factories live in `database/factories`. `UserFactory` builds `Modules\Identity\Infrastructure\Eloquent\UserModel` and defaults `role_id` to the `user` role.
- Factories create **infrastructure** records only for integration/feature tests. Application tests build domain objects directly.
- Named states for common cases: `active product`, `archived variant`, `paid order`, `admin user`.
- Never rely on a globally seeded database for tests. Each test creates the rows it needs.
- Seeders remain for local/demo data only; tests must not depend on them.

## 4. Command conventions

```bash
php artisan test --compact                 # whole suite
php artisan test --compact --filter=PlaceOrder
vendor/bin/pest modules/Ordering/Tests     # one module
vendor/bin/pest --arch                     # architecture tests only
vendor/bin/pint --dirty                    # before committing
```

## 5. CI stages

1. **Static:** Pint (`--test`), Pest arch tests, PHPStan (introduce in phase 2 if the team wants it).
2. **Fast:** unit + application tests (no DB, should finish in seconds).
3. **Database:** integration + feature tests on in-memory SQLite; a nightly/CI MySQL job for engine-specific behaviour.
4. **Critical path:** checkout, reservation concurrency and webhook idempotency always run on PRs that touch those modules.

## 6. Coverage expectations (pragmatic)

| Layer | Target |
|---|---|
| Domain | High (~90%) — rules are pure and cheap to cover. |
| Application | High on failure branches; happy paths covered by feature tests too. |
| Infrastructure | Cover adapter contracts and failure mapping, not line-by-line getters. |
| Presentation | Cover each endpoint's success + auth + validation cases. |
| Overall | Trend, not a hard gate. Never add a test that only asserts an implementation detail. |

## 7. When a test needs a dependency

If a unit/application test becomes hard because of a framework or DB dependency, that is a design signal: extract a port and move the mechanism to Infrastructure. Do not "just use `RefreshDatabase`" in an Application test — that hides a boundary violation.

## 8. First-phase test set (essential)

Before any feature is called done, these must exist:

1. Domain tests for money, variant availability, order state machine, coupon cap.
2. Application test for `PlaceOrder` (success + insufficient stock + duplicate key + payment failure).
3. Application test for `ReserveStock` concurrency-equivalent behaviour.
4. Feature tests for login (implemented: admin/user success, invalid credentials, validation, rate limiting) and logout (implemented: token revocation, unauthenticated rejection, token reuse), plus future register, browse products, add to cart, checkout, and webhook replay.
5. Architecture tests enforcing domain purity and no cross-module imports.

Everything else can grow with the features.
