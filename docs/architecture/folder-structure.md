# Laravel 13 Folder Structure

> Status: **Design proposal — awaiting review**. The `modules/Identity` scaffold (including login Presentation and routes), root PSR-4 mapping, and module test suite now exist; the remainder is proposed.

## 1. Proposed tree

```
velora-backend/
├── backend-app/
│   ├── app/
│   │   ├── Http/
│   │   │   ├── Controllers/Controller.php        # base controller only
│   │   │   ├── Middleware/                       # app-wide, thin (e.g. request id)
│   │   │   └── Requests/                         # cross-cutting requests only
│   │   ├── Console/Commands/                     # thin orchestration commands
│   │   └── Providers/
│   │       ├── AppServiceProvider.php            # framework bindings only
│   │       └── ModuleServiceProvider.php         # optional base class for module providers
│   ├── bootstrap/
│   │   ├── app.php                               # add api route registration (future)
│   │   └── providers.php                         # module providers registered here
│   ├── config/
│   │   └── ...                                   # Laravel config; no domain config here
│   ├── database/
│   │   ├── migrations/                           # flat, module-prefixed filenames
│   │   ├── seeders/                              # local/demo data only
│   │   └── factories/                            # only if shared across modules
│   ├── modules/
│   │   ├── Identity/
│   │   │   ├── Domain/
│   │   │   │   ├── Entities/
│   │   │   │   ├── ValueObjects/
│   │   │   │   ├── Events/
│   │   │   │   ├── Repositories/                 # interfaces only
│   │   │   │   └── Services/                     # optional: true domain services
│   │   │   ├── Application/
│   │   │   │   ├── Commands/                     # one use case = one class
│   │   │   │   ├── Queries/
│   │   │   │   ├── DTOs/
│   │   │   │   ├── Ports/
│   │   │   │   └── Events/                       # listeners this module owns
│   │   │   ├── Infrastructure/
│   │   │   │   ├── Eloquent/                     # models + query builders
│   │   │   │   ├── Repositories/                 # implementations of Domain interfaces
│   │   │   │   ├── Adapters/                     # PSP, storage, HTTP clients
│   │   │   │   └── Providers/
│   │   │   │       └── IdentityServiceProvider.php
│   │   │   ├── Presentation/
│   │   │   │   └── Http/
│   │   │   │       ├── Controllers/
│   │   │   │       ├── Requests/
│   │   │   │       ├── Resources/
│   │   │   │       └── routes.php
│   │   │   └── Tests/
│   │   │       ├── Unit/
│   │   │       ├── Integration/
│   │   │       └── Feature/
│   │   ├── Customers/        # same four layers (+ Tests)
│   │   ├── Catalog/
│   │   ├── Inventory/
│   │   ├── Cart/
│   │   ├── Ordering/
│   │   ├── Payments/
│   │   └── Promotions/
│   ├── shared/
│   │   ├── Domain/
│   │   │   └── ValueObjects/                     # Money, Id, Uuid, Sku-like primitives
│   │   ├── Application/
│   │   │   └── Contracts/                        # Result, DTO base, Clock interface
│   │   ├── Infrastructure/
│   │   │   └── Clock/                            # SystemClock implementation
│   │   └── Testing/                              # shared fakes and domain builders
│   ├── routes/
│   │   ├── api.php                               # /api/v1 prefix + common middleware
│   │   ├── web.php                               # keep minimal
│   │   └── console.php
│   ├── tests/
│   │   ├── Pest.php
│   │   ├── TestCase.php
│   │   ├── Architecture/                         # boundary & layer enforcement
│   │   └── Feature/                              # only cross-module smoke tests
│   ├── public/, resources/, storage/            # Laravel defaults
│   ├── composer.json                             # future: PSR-4 for Modules\ and Shared\
│   └── phpunit.xml
├── docs/                                         # this documentation
├── frontend-app/
└── AGENTS.md                                     # only project instruction file
```

Only the root `AGENTS.md` is a project instruction file. There is no `backend-app/AGENTS.md` and no `backend-app/CLAUDE.md`.

Module tests are discovered through the `Modules` testsuite added to `phpunit.xml`.

The simplified example in root `AGENTS.md` §3 is illustrative; it maps to the canonical folders shown above:

| Example in `AGENTS.md` | Canonical folder here | Note |
|---|---|---|
| `Domain/Entities`, `ValueObjects`, `Repositories`, `Events` | Same names | No change; `Repositories` holds interfaces only |
| `Application/UseCases` | `Application/Commands` + `Application/Queries` | One class per use case, with `handle()` |
| `Application/DTOs` | `Application/DTOs` | Plus `Ports/` for capability interfaces and `Events/` for listeners this module owns |
| `Infrastructure/Persistence` | `Infrastructure/Eloquent` + `Infrastructure/Repositories` | Eloquent models/query builders vs. implementations of Domain repository interfaces |
| `Presentation/Controllers`, `Requests`, `Resources` | Same names under `Presentation/Http/` | Plus `routes.php` registered by the module provider |

This is naming reconciliation only; it adds no new module, layer, or architectural decision.

## 2. Important directories

| Directory | Why it exists | Rule |
|---|---|---|
| `modules/` | One folder per bounded context; the unit of ownership. | A module never imports another module's `Domain`, `Infrastructure`, or Eloquent classes. |
| `modules/{M}/Domain` | Business model, framework-free. | No `Illuminate\*`, no config, no SQL. |
| `modules/{M}/Application` | Use cases and ports; the module's public surface. | Other modules call these interfaces only. |
| `modules/{M}/Infrastructure` | Eloquent, PSP adapters, outbox, queue jobs. | Detail code; never returned to Presentation as domain models. |
| `modules/{M}/Presentation` | HTTP boundary. | Controllers call one use case, then format the response. |
| `modules/{M}/Tests` | Tests live with the module they exercise. | Keep the same four-layer naming inside tests. |
| `shared/` | Universal primitives only. | Never entities, repositories, or business rules. |
| `database/migrations/` | One flat directory, prefixed per module. | Cross-module FKs are prohibited, so ordering is simple. |
| `routes/api.php` | Single versioned entry point. | Includes module route files; does not define business logic. |
| `tests/Architecture` | Executable architecture rules. | Runs on every CI build. |

## 3. Service provider registration

Each module owns a provider at `modules/{M}/Infrastructure/Providers/{M}ServiceProvider.php`. It:

1. Binds the module's public interfaces (Application ports, repository interfaces) to their Infrastructure implementations.
2. Registers event listeners owned by the module.
3. Module routes are composed centrally in `routes/api.php`, which requires `Presentation/Http/routes.php`. The provider does not call `loadRoutesFrom()` for API routes, avoiding duplicate registration.
4. Registers console commands and scheduled tasks the module owns.
5. Optionally loads module-local migrations via `$this->loadMigrationsFrom(...)` (only if the flat directory is later abandoned).

Registration is explicit in `bootstrap/providers.php` (one entry per module). An auto-discovery registrar is **not** needed for eight modules; explicit registration is easier to reason about and makes dependency order visible.

## 4. Route registration

`bootstrap/app.php` currently registers only `web.php` and `console.php`. In the implementation phase it will also register `routes/api.php`, which will:

```php
Route::prefix('v1')
    ->middleware(['auth:sanctum', 'throttle:api'])
    ->group(function (): void {
        // one require per module's Presentation/Http/routes.php
    });
```

Rules:
- Version prefix in **one** place (`api.php`), not in each module.
- Public routes (register, login, product browse, webhooks) opt out of auth explicitly in the module's route file.
- Admin routes are a separate group with an admin role middleware (see [authentication.md](authentication.md)).
- Route names follow `v1.{resource}.{action}`.

## 5. Migrations

- Start with Laravel's default flat `database/migrations/`. Prefix filenames by module order: Identity → Catalog → Customers → Inventory → Cart → Promotions → Ordering → Payments.
- Each migration docblock names its owning module.
- Do not create migrations per module yet: a custom loader adds indirection for little benefit at this size.
- Switch to `loadMigrationsFrom()` in module providers only when the flat folder becomes hard to navigate.

## 6. Composer autoload

`Modules\` is now mapped; `Shared\` remains optional until a universal primitive is actually needed:

```json
"psr-4": {
  "App\\": "app/",
  "Modules\\": "modules/",
  "Database\\Factories\\": "database/factories/",
  "Database\\Seeders\\": "database/seeders/"
}
```

`IdentityServiceProvider` is registered in `bootstrap/providers.php`.

## 7. Optional folders — introduce only when needed

| Folder | Introduce when | Do not create if |
|---|---|---|
| `Domain/Services/` | A rule genuinely spans two aggregates in the same context. | It would just wrap one entity method. |
| `Application/EventHandlers/` | A module owns more than two listeners. | One listener can live beside its use case. |
| `Application/Queries/` | Read paths outnumber write paths (catalog browsing). | Only one or two simple reads. |
| `Infrastructure/Adapters/` | More than one external provider exists. | Single simple client; put it in `Infrastructure/` directly. |
| `Infrastructure/ReadModels/` | Reports need denormalised projections. | Normal Eloquent reads suffice. |
| `Infrastructure/Outbox/` | An event must survive process failure. | In-process dispatch inside a DB transaction is enough. |
| `database/factories/` | A factory is shared by several modules. | Each module keeps its own test builders. |
| `config/modules.php` | Module behaviour needs tunable flags (reservation TTL, coupon rules). | Values can be injected from standard config. |
| `app/Http/Middleware/` | A middleware applies to the whole API (request id, rate limiting). | It is module-specific — keep it in the module. |
| `tests/Feature/` (root) | A test crosses more than one module. | All tests stay inside module `Tests/`. |

## 8. Laravel 13 conventions to follow

- Anonymous migration classes (`return new class extends Migration`).
- `#[Fillable]`, `#[Hidden]` attributes and `casts()` method style on models (as in the existing `User` model).
- Package auto-discovery through `extra.laravel.providers` or explicit `bootstrap/providers.php` registration.
- Pest 4 with `pest-plugin-laravel`, `php artisan make:test --pest` for new tests.
- `bootstrap/app.php` `withRouting()` / `withMiddleware()` / `withExceptions()` instead of old Kernel files.
- Keep `health: '/up'` as configured.
