# Architecture Rules

> Status: **Design proposal — awaiting review**.
> These rules become mandatory once approved. They are deliberately short enough to remember.

## 1. Dependency rules

1. Dependencies point inward: `Presentation → Application → Domain`; `Infrastructure → Application → Domain`. Domain depends on nothing but the shared kernel.
2. A module may depend on another module's **public application interfaces and events only** — never on its Domain, Infrastructure, Eloquent models, or migrations.
3. The module dependency graph is acyclic. The approved edges are listed in [modular-monolith.md](modular-monolith.md#3-module-catalog). A new edge requires updating that document in the same PR.
4. `Shared\` contains only universal primitives (Money, Id, Clock, basic DTO types). Never put entities, aggregates, or business services there.
5. No `Illuminate\*` import inside any `Modules\*\Domain\*` file.

## 2. Module communication rules

6. Synchronous cross-module calls go through a typed interface in the caller's `Application` layer, implemented by an adapter in the caller's `Infrastructure`.
7. Events are facts in past tense with immutable DTO payloads. They never contain Eloquent models or instruct a consumer to perform a command.
8. Domain events are dispatched in-process (synchronous) by default. Use the outbox/queue only for external side effects or retryable work (webhooks, email, reservation expiry).
9. No cross-module database joins, foreign keys, or raw table reads. Cross-module references are plain typed IDs stored by the referencing module.
10. Reporting/analytics reads use projections, never live queries into another module's tables.

## 3. Naming conventions

| Thing | Convention | Example |
|---|---|---|
| Module namespace | `Modules\{Context}` | `Modules\Ordering` |
| Layer namespace | `Modules\{Context}\{Layer}` | `Modules\Ordering\Application` |
| Use case | Verb phrase, one class, `handle()` | `PlaceOrder`, `CancelOrder` |
| Command / query | `{UseCase}Command`, `{UseCase}Query` | `ReserveStockCommand` |
| Result DTO | `{UseCase}Result` | `PlaceOrderResult` |
| Port interface | Capability name, no `Interface` suffix | `PaymentPort`, `InventoryPort`, `Clock` |
| Adapter | `{Port}{Technology}` | `StripePaymentGateway`, `EloquentOrderRepository` |
| Eloquent model | `{Concept}Model` inside `Infrastructure` | `OrderModel` |
| Domain event | Past tense | `OrderPlaced`, `PaymentCaptured` |
| Event listener/handler | `{Event}Handler` | `PaymentCapturedHandler` |
| Migration | `YYYY_MM_DD_HHMMSS_{action}_{table}.php` | `2026_01_15_000001_create_orders_table.php` |
| API route name | `v1.{resource}.{action}` | `v1.orders.store` |
| Pest test file | `{UseCase}Test.php` / `{Concept}Test.php` | `PlaceOrderTest.php` |

Use the ubiquitous language from [domain-analysis.md](domain-analysis.md#4-ubiquitous-language-use-these-terms-everywhere). No synonyms ("basket", "item" for variant, "promo").

## 4. Business logic placement

11. Invariants live in entities/aggregates in `Domain`.
12. Orchestration of a single use case lives in one `Application` handler.
13. Rules involving more than one context stay in the orchestrating context's Application layer via ports; they are never implemented by reaching into the other module's Domain.
14. Controllers, requests, resources and middleware contain **no** business decisions.
15. If a rule needs `config()` or `env()`, inject the value as a port/DTO; do not read it inside Domain or Application.

## 5. Database ownership

16. Every table has exactly one owning module, documented in [database-design.md](../database/database-design.md#2-table-ownership).
17. Only the owning module's `Infrastructure` may write to its tables. Other modules may only use its public interface.
18. Cross-module foreign keys are prohibited. Use plain typed IDs and validate through the owning module's interface when the relationship must be trustworthy.
19. Monetary amounts are integer minor units plus a currency code; never `float`.
20. Historical facts (order lines, addresses, prices) are snapshots, never live references.
21. Append-only where history matters: `stock_movements`, `payment_attempts`, `payment_webhook_events`.

## 6. Testing requirements

22. Every domain invariant has a pure unit test (no Laravel boot).
23. Every use case has an Application test with fake ports — no database.
24. Every repository adapter has an integration test against a real database engine.
25. Every API endpoint has a feature test covering success, validation failure and authorization failure.
26. Architecture tests enforce rules 1–5 on every CI run.
27. A bug fix adds a regression test before the fix.

See [testing-strategy.md](../development/testing-strategy.md).

## 7. Error handling

28. Domain failures throw domain-specific exceptions (`InsufficientStock`, `InvalidCoupon`, `InvalidOrderTransition`). Infrastructure exceptions never cross into Domain.
29. Application handlers translate domain exceptions into result types or exceptions that Presentation maps to HTTP. They never return `null` to signal failure.
30. External calls (PSP, HTTP, filesystem) have explicit timeouts and retries; failures produce compensation paths, not silent success.
31. Webhook/idempotency endpoints are safe to retry: uniqueness constraints on `idempotency_key` / provider event id.
32. Never log passwords, tokens, card data, or full addresses. Log identifiers and reasons.
33. Roll back transactions only for the work inside that transaction; after commit, compensate with a follow-up command/event.

## 8. API response conventions

34. All endpoints are under `/api/v1` and require JSON (`Accept: application/json`).
35. Success envelope:

```json
{
  "data": { "id": 42, "status": "pending" },
  "meta": { "request_id": "01J..." }
}
```

36. Validation error envelope (Laravel default shape kept consistent):

```json
{
  "message": "The given data was invalid.",
  "errors": { "email": ["The email field is required."] }
}
```

37. Domain/authorization errors use stable machine-readable codes, not free text as the only signal. Implemented codes include `invalid_credentials`, `unauthenticated`, `forbidden`, and `brand_exists`:

```json
{
  "error": { "code": "insufficient_stock", "message": "Requested quantity is not available." }
}
```

38. Status codes: `200` read/update, `201` create, `202` accepted for async work, `204` delete/no content, `400` malformed, `401` unauthenticated, `403` unauthorized, `404` not found, `409` state conflict (invalid transition, duplicate checkout), `422` validation, `429` rate limited, `500` unexpected.
39. List responses include `data` plus `links`/`meta` pagination fields; no bare arrays at top level.
40. Never expose internal module names, SQL, or stack traces in API responses.

## 9. Definition of done (PR checklist)

- [ ] Change stays inside the owning module; no cross-module model/table access.
- [ ] Business logic is in Domain/Application, not the controller.
- [ ] New dependency edge is documented or absent.
- [ ] Tests added at the appropriate levels (unit / application / feature).
- [ ] Architecture tests pass (`php artisan test --compact`).
- [ ] Pint passes (`vendor/bin/pint --dirty`).
- [ ] API change documented in the relevant doc; response envelope followed.
- [ ] No new table without an owner named in `database-design.md`.
- [ ] Assumptions or new ambiguities recorded in `domain-analysis.md`.

## 10. Changing a rule

Rules are not permanent. Propose a change by updating this file and the affected design doc in the same PR, with a short rationale. Architecture changes must be reviewed, not silently introduced in a feature PR.
