# Clean Architecture Inside Each Module

> Status: **Design proposal — awaiting review**.

## 1. Goal

Business rules must be testable and changeable without Laravel, Eloquent, MySQL, or a PSP in the picture. Frameworks and databases are *details* plugged in at the edge.

This is applied **inside each module** from [modular-monolith.md](modular-monolith.md). We do not create layers across the whole application in a way that would merge all domains into one "Domain" folder.

## 2. The four layers

| Layer | Namespace pattern | Responsibility | May depend on |
|---|---|---|---|
| **Domain** | `Modules\{Module}\Domain` | Entities, value objects, aggregates, domain services, repository interfaces, domain events, business invariants. Pure PHP. | Shared kernel only |
| **Application** | `Modules\{Module}\Application` | Use cases (command/query handlers), DTOs, application services, ports for external capabilities, event handlers that orchestrate. | Domain, Shared |
| **Infrastructure** | `Modules\{Module}\Infrastructure` | Eloquent models & repository implementations, query builders, PSP/storage adapters, outbox, console commands, config. | Application, Domain, Shared, Laravel, packages |
| **Presentation** | `Modules\{Module}\Presentation` | HTTP controllers, FormRequests, API Resources, middleware, route definitions. | Application, Shared, Laravel HTTP |

The dependency rule: **arrows point inward**. An outer layer may depend on an inner layer; an inner layer may never depend on an outer one.

```mermaid
flowchart TB
    P["Presentation<br/>controllers, requests, resources, routes"]
    A["Application<br/>use cases, DTOs, ports, event handlers"]
    D["Domain<br/>entities, VOs, aggregates, events, repo interfaces"]
    I["Infrastructure<br/>Eloquent, PSP adapter, outbox, storage"]

    P --> A
    I --> A
    I --> D
    A --> D
    D -.->|"never"| I
    D -.->|"never"| P
    A -.->|"never"| P
    P -.->|"never, except via container interface"| I
    S["Shared Kernel<br/>Money, Id, Clock, DTO primitives"] --> D
    S --> A
    S --> I
    S --> P
```

## 3. Concrete class placement (example: Ordering)

| Layer | Example classes |
|---|---|
| Domain | `Order`, `OrderItem`, `OrderStatus`, `OrderNumber`, `PriceSnapshot`, `AddressSnapshot`, `Money`, `OrderRepository` (interface), `OrderPlaced` (event) |
| Application | `PlaceOrder`, `PlaceOrderCommand`, `PlaceOrderResult`, `CancelOrder`, `GetOrder`, `CatalogPriceProvider` (port), `InventoryPort` (port), `PaymentPort` (port), `OrderPlacedHandler` |
| Infrastructure | `EloquentOrderRepository`, `OrderModel`, `HttpCatalogPriceProvider`, `InventoryClient`, `PaymentClient`, `DatabaseCheckoutIdempotencyStore`, `PublishOrderEvents` |
| Presentation | `OrderController`, `PlaceOrderRequest`, `OrderResource`, `routes.php` (registered by module provider) |

The convention is: **one use case = one class** with a single `handle()` method. Avoid a generic `OrderService` with 20 methods.

## 4. Domain purity

`Domain/` must contain **no**:

- `use Illuminate\...`
- Eloquent models, query builders, collections with query methods
- HTTP concepts (requests, status codes, JSON)
- SQL, migrations, config lookups
- PSP SDKs or filesystem calls

Use plain PHP arrays/objects, `DateTimeImmutable`, and small value objects. Repository interfaces are expressed in domain terms and return domain objects:

```php
interface OrderRepository
{
    public function findById(OrderId $id): ?Order;
    public function save(Order $order): void;
}
```

Not `find(int $id): ?OrderModel`.

## 5. Rules that prevent common leaks

### 5.1 Controllers must not contain business logic

A controller may: validate the request shape, call one use case, format the response. It must not: compute totals, check stock, decide order state, call Eloquent, or access another module.

```php
// Presentation — correct shape (illustrative, not implemented)
final class OrderController
{
    public function store(PlaceOrderRequest $request, PlaceOrder $placeOrder): JsonResponse
    {
        $result = $placeOrder->handle(PlaceOrderCommand::fromRequest($request));
        return OrderResource::make($result->order)->response()->setStatusCode(201);
    }
}
```

### 5.2 Domain must not depend on Laravel

Enforced by Pest architecture tests:

```php
arch('domain is framework-independent')
    ->expect('Modules\*\Domain\*')
    ->not->toUse(['Illuminate\*', 'Laravel\*', 'Illuminate\Database\Eloquent\*']);
```

### 5.3 No direct access to another module's internals

```php
arch('modules do not import another module infrastructure')
    ->expect('Modules\*')
    ->not->toUse('Modules\*\Infrastructure\*')
    ->orExpect('Modules\Shared\*'); // adjust namespaces precisely

arch('domain does not leak into infrastructure of other modules')
    ->expect('Modules\Ordering\Domain\*')
    ->not->toUse('Modules\Catalog\*');
```

(Exact patterns will be tuned when the module namespaces exist.)

### 5.4 No circular dependencies

Allowed module dependency edges are defined in [modular-monolith.md](modular-monolith.md#3-module-catalog) and checked by an arch test that forbids, for example, `Modules\Catalog\*` from using `Modules\Ordering\*`. Payments→Ordering is events only, never a class import.

### 5.5 Infrastructure concerns must not leak into business logic

- No `env()`/`config()` calls in Domain or Application. Configuration is injected at the composition root (service provider) as DTOs/ports.
- Eloquent models never leave `Infrastructure`. Use cases return domain objects or DTOs.
- External identifiers (PSP ids, file paths) are mapped to value objects at the boundary.
- Timestamps in domain use `Clock` from the shared kernel, not `now()` scattered through business rules.

## 6. Where pragmatism wins

Clean Architecture is a set of boundaries, not a mandate to create five files per concept.

| Temptation | Decision |
|---|---|
| Repository interface for every Eloquent read | **No.** Simple list/filter reads may use a query object in `Infrastructure` exposed via an Application query. Add a repository only when the domain needs to persist an aggregate or when swapping storage is plausible. |
| Separate `Domain/Service`, `Application/Service`, `Infrastructure/Service` folders everywhere | **No.** Create folders when a layer has 3+ classes of that kind. Empty folders are noise. |
| Command bus / CQRS library | **No.** Plain handler classes with typed commands. Introduce a bus only if middleware (logging, idempotency, transactions) becomes repetitive. |
| Domain events for every CRUD action | **No.** Only facts other contexts or future processes need to react to. |
| DTO mapping library | **No.** Static `fromArray()`/`toArray()` methods are enough. |
| Full EAV for product attributes | **No.** Strings on `product_variants` until requirement #13 is answered. |

## 7. Layer checklist for a new class

Before adding a class, answer:

1. Does it contain a business rule that must survive a framework change? → `Domain`.
2. Does it orchestrate a single use case or translate between contexts? → `Application`.
3. Does it talk to MySQL, a PSP, the filesystem, or the queue? → `Infrastructure`.
4. Does it parse HTTP or shape a JSON response? → `Presentation`.
5. Is it a universal primitive (Money, Id, Clock)? → `Shared`.

If the answer is unclear, put the *decision logic* in Application/Domain and the *mechanism* in Infrastructure.

## 8. Enforcement in CI

The architecture tests described here run in the same Pest suite as feature tests. A PR that adds a layer violation fails CI even if all behaviour tests pass. Details and test layout: [testing-strategy.md](../development/testing-strategy.md).
