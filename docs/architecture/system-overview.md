# VELORA Backend — System Overview

> Status: **Design proposal — awaiting review**. The Identity scaffold (roles, `users.role_id`, seeders) and `POST /api/v1/login` / `POST /api/v1/logout` have been implemented; see [folder-structure.md](folder-structure.md).

## 1. Purpose

VELORA is an e-commerce platform for clothing and shoes. This document set defines the intended backend architecture *before* implementation begins, so that early code does not hard-code boundaries that will be expensive to undo later.

This document is the entry point. Read it first, then follow the links to the detailed design.

## 2. Repository state at the time of design

The repository is a monorepo with two applications and shared documentation:

| Path | Current state |
|---|---|
| `backend-app/` | Laravel 13 skeleton plus the `modules/Identity` scaffold (roles, `users.role_id`, seeders, login/logout), Sanctum, and `/api/v1/login` + `/api/v1/logout`. No other API endpoints yet. |
| `frontend-app/` | React 19 + Vite skeleton. No API client or domain code yet. |
| `docs/` | Only `README.md`, which names the intended documents. |

Specific facts that constrain the design:

- `backend-app/composer.json` requires `php: ^8.3`, `laravel/framework: ^13.17`, and `laravel/sanctum`; Pest 4 and Pint are installed. PSR-4 maps `Modules\` to `modules/`.
- `backend-app/bootstrap/app.php` registers only `web.php` and `console.php`; it already renders JSON for `api/*` requests. An `api.php` route file must be added in the implementation phase.
- `config/database.php` defaults to SQLite, while `.env.example` configures MySQL. `phpunit.xml` forces in-memory SQLite for tests.
- The `User` model uses Laravel 13 attribute style (`#[Fillable]`, `#[Hidden]`) and a `casts()` method — new code should follow that style.
- No `.env`; roles now exist in the Identity module; no product/order code exists yet.

The design below is therefore greenfield with a few framework conventions already fixed.

## 3. Target technology stack

| Concern | Target | Note |
|---|---|---|
| Language | PHP 8.5 | Current constraint is `^8.3`; raise it in the implementation phase. |
| Framework | Laravel 13 | Already scaffolded. |
| Database | MySQL | Use for real data; SQLite in-memory for most tests. |
| API | REST over JSON, versioned (`/api/v1`) | No GraphQL, no RPC. |
| Authentication | Laravel Sanctum | To be installed in phase 1. |
| Testing | Pest 4 | Already installed. |
| Cache / queue | Redis + Laravel Queue | Deferred; design leaves a port for them. |
| Deployment | Single Laravel application | Modular monolith, no separate services yet. |

## 4. Architectural vision

Three approaches are combined, each solving a different problem:

1. **Domain-Driven Design** decides *where the boundaries are*. We model business capabilities and language first, then draw module lines around them.
2. **Modular Monolith** decides *how we deploy*. Modules are strongly bounded inside one application and one database, without the operational cost of microservices.
3. **Clean Architecture** decides *how code inside a module is arranged*. Dependencies point toward business logic; Laravel and MySQL are details at the edge.

```mermaid
flowchart TB
    FE["React frontend<br/>(frontend-app)"] -->|"HTTPS / JSON /api/v1"| API["Laravel 13 API<br/>(backend-app)"]
    API --> MOD["Modular monolith<br/>8 bounded modules"]
    MOD --> DB[("MySQL<br/>one database, module-owned tables")]
    MOD -.->|"later"| Q["Redis / Queue"]
    MOD -.->|"later"| S3["Object storage<br/>(product images)"]
```

## 5. Core principles

- **One database, many owners.** Every table has exactly one owning module. Other modules never write to it, and never join to it in Eloquent.
- **No cross-module foreign keys.** Cross-module references are plain typed IDs; integrity is enforced by the owning module's public interface and by events. (Rationale and trade-off: [database-design.md](../database/database-design.md#3-cross-module-references).)
- **Talk through interfaces and events, not through models.** A module exposes application-level commands/queries and publishes domain events; it does not expose Eloquent classes.
- **Domain code is plain PHP.** No `Illuminate\*`, no Eloquent, no MySQL inside `Domain/`.
- **The database transaction is a business decision.** Each use case declares its own boundary; external calls (PSP, email) never happen inside a DB transaction.
- **Boring first.** Repositories, read models, event buses and ports are introduced only where they buy real isolation. Empty "service" and "repository" folders are not created for their own sake.

## 6. Proposed bounded contexts and modules

| # | Context / module | Role |
|---|---|---|
| 1 | Identity & Access | Users, authentication, roles, permissions, tokens |
| 2 | Customers | Customer profiles and addresses |
| 3 | Catalog | Products, categories, variants, images |
| 4 | Inventory | Stock levels, reservations, movements |
| 5 | Cart | Active carts and cart items |
| 6 | Ordering | Checkout, orders, order items, order state |
| 7 | Payments | Payment attempts, captures, refunds, PSP adapter |
| 8 | Promotions | Coupons, discounts, redemption records |

Deferred until requirements are clearer: **Fulfilment/Shipping**, **Notifications**, **Returns/RMA**, **Tax**, **Multi-store**. See [domain-analysis.md](domain-analysis.md#7-missing-and-ambiguous-requirements).

## 7. Document map

| Document | Answers |
|---|---|
| [domain-analysis.md](domain-analysis.md) | What is the business, which parts are core, what rules and language matter? |
| [bounded-contexts.md](bounded-contexts.md) | Where are the boundaries and how do contexts relate? |
| [modular-monolith.md](modular-monolith.md) | What are the modules, how do they communicate, and how do cross-module workflows behave? |
| [clean-architecture.md](clean-architecture.md) | How is code arranged inside a module? |
| [folder-structure.md](folder-structure.md) | What does the Laravel 13 directory tree look like? |
| [authentication.md](authentication.md) | How do Sanctum auth, roles and authorization work? |
| [architecture-rules.md](architecture-rules.md) | What rules must every future PR follow? |
| [database-design.md](../database/database-design.md) | Which tables exist, who owns them, what are the keys and constraints? |
| [erd.md](../database/erd.md) | Visual data model. |
| [testing-strategy.md](../development/testing-strategy.md) | What to test at each level with Pest. |

## 8. Assumptions

These are explicit starting assumptions, not decisions made on your behalf:

1. Single store, single currency (currency stored anyway), single warehouse.
2. Customers and admins are the only actor types at launch.
3. Checkout requires authentication; guest checkout is **not** assumed.
4. Prices are stored in minor units (cents) as integers.
5. Product "size" and "color" are variant attributes represented as simple strings at first.
6. Stock is reserved at checkout, not when adding to cart.
7. Payment is an external PSP integration; provider choice is open.
8. One deployment unit and one MySQL database for the foreseeable future.

Each assumption is revisited in section 7 of `domain-analysis.md` and must be confirmed before the related phase begins.
