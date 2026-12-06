# Modular Monolith Design

> Status: **Design proposal — awaiting review**.
> Boundaries come from [bounded-contexts.md](bounded-contexts.md); internal layering from [clean-architecture.md](clean-architecture.md).

## 1. Decision

Ship **one Laravel application, one deployable, one MySQL database**, containing strongly bounded modules. Do not create microservices now.

**Reasoning:**

- The domain is still changing (see unresolved requirements). Distributed systems make changing boundaries expensive; in-process calls make them cheap.
- A modular monolith gives a single transaction boundary, which greatly simplifies checkout and stock consistency.
- Modules can be extracted into services later **if** their public interfaces and events are already clean. The discipline, not the deployment topology, is what matters.
- Operational complexity (deployments, tracing, network failures, distributed transactions) is avoided at a stage where business risk is higher than scaling risk.

The cost accepted: no independent scaling, no independent deployment, and a blast radius of one process. These are acceptable for VELORA's current stage.

## 2. Module rules in one sentence

A module owns its tables and its model; it exposes commands, queries and events; it never imports another module's internals.

## 3. Module catalog

| Module | Responsibilities | Owns (tables) | Exposes | Must not access directly | Depends on |
|---|---|---|---|---|---|
| **Identity** | Register, authenticate, issue/revoke tokens, roles | `users` (with `role_id`), `roles`, `permissions` (deferred), Sanctum tokens | `RegisterUser`, `AuthenticateUser`, `AssignRole`, `IsAdmin`, `UserRegistered` event | Other modules' tables/models; request-supplied role fields | Shared kernel only |
| **Customers** | Profile, address book | `customer_profiles`, `customer_addresses` | `CreateProfileForUser`, `GetAddressSnapshot`, `CustomerProfile` query | Identity's `users` table (uses `user_id` + event) | Identity (event), Shared |
| **Catalog** | Brands, categories, products, variants, images, prices | `brands`, `categories`, `products` (with `brand_id`), `product_variants`, `product_images` | `CreateBrand` (admin-only), `GetSellableVariant`, `GetVariantPrice`, `ListProducts`, variant events | Inventory stock tables; order tables | Shared |
| **Inventory** | Stock levels, reservations, movements | `stock_items`, `stock_reservations`, `stock_movements` | `ReserveStock`, `ReleaseReservation`, `GetAvailability`, `ReservationExpired` | Catalog Eloquent models; order tables | Catalog (event), Shared |
| **Cart** | Active cart, cart items, expiry | `carts`, `cart_items` | `GetCartForCheckout`, `AddItem`, `ClearCart` | Inventory tables; order tables | Catalog (ACL), Identity (auth), Shared |
| **Ordering** | Checkout, orders, order items, state machine | `orders`, `order_items`, `checkout_requests` | `PlaceOrder`, `CancelOrder`, `GetOrder`, order events | Catalog/Customers/Inventory/Payment Eloquent models or tables | Catalog, Customers, Cart, Inventory, Promotions, Payments (all via ports) |
| **Payments** | Payment intents, capture results, refunds, webhooks | `payments`, `payment_attempts`, `refunds`, `payment_webhook_events` | `CreatePayment`, `RefundPayment`, `GetPaymentStatus`, payment events | Order Eloquent models/tables (uses `order_id` + DTO) | Shared; PSP through port |
| **Promotions** | Coupons, discount calculation, redemptions | `coupons`, `coupon_redemptions` | `ValidateCoupon`, `CalculateDiscount`, `RecordRedemption` | Order tables; Catalog tables | Shared; Catalog price passed in as DTO |

**Dependency direction between modules:** low-level providers (Identity, Catalog, Promotions) ← orchestrators (Cart, Ordering). Payments depends on no business module; it receives a plain `order_id` and amount. No module depends on Ordering except through its published events. This keeps the graph acyclic:

```mermaid
flowchart LR
    ID[Identity] --> CU[Customers]
    CU --> OR[Ordering]
    CA[Catalog] --> IN[Inventory]
    CA --> CA_RT[Cart]
    CA --> OR
    CA_RT --> OR
    PR[Promotions] --> OR
    IN --> OR
    OR --> PA[Payments]
    PA -.->|events only| OR
```

## 4. How modules communicate

Three mechanisms, in preference order:

### 4.1 Public application interface (synchronous)

A module's `Application` layer exposes a small set of typed interfaces, e.g.:

```php
interface ReserveStock
{
    public function handle(ReserveStockCommand $command): ReservationResult;
}
```

Callers depend on the interface (registered in the container to the module's handler), never on an Eloquent model or repository from the other module. Inputs and outputs are immutable DTOs.

### 4.2 Domain events (facts)

Published in past tense: `OrderPlaced`, `PaymentCaptured`, `StockReserved`, `UserRegistered`, `VariantArchived`. Handlers are registered by the consuming module. Dispatch is **in-process and synchronous first** (one DB transaction is possible); an outbox table + queue is introduced only when an operation must survive process failure or be retried independently (payment webhooks, emails, reservation expiry). Events are versioned DTOs with a stable payload contract.

### 4.3 Anti-corruption layer (ACL)

When Ordering needs a product price, it calls its own `CatalogPriceProvider` interface; the adapter lives in Ordering's `Infrastructure` and translates Catalog's DTO into Ordering's `PriceSnapshot` value object. Catalog's vocabulary never appears in Ordering's domain.

**Not allowed:** direct `Modules\Catalog\Infrastructure\Eloquent\Product::find()`, cross-module joins, or reading another module's table with the query builder. Architecture tests enforce this.

## 5. Transaction strategy

| Use case | Transaction boundary | External calls |
|---|---|---|
| Register user | Single DB transaction in Identity | Email via queued listener after commit |
| Add to cart | Single DB transaction in Cart | Catalog ACL query before write (read-only) |
| Checkout | One DB transaction: idempotency record + order + items + reservation marker + redemption | Payment creation **after commit**; failure compensation |
| Reserve stock | Own transaction in Inventory with row lock / conditional update | None |
| Payment webhook | Own transaction in Payments, idempotency by provider event id | None (PSP already called us) |
| Refund | Payments transaction records refund; PSP call outside transaction | PSP call with retry + reconciliation |

Rule: **never hold a DB transaction open while calling a PSP, mailer, or HTTP API.**

## 6. Cross-module workflows

### 6.1 Customer registration

```mermaid
sequenceDiagram
    participant FE as Frontend
    participant ID as Identity
    participant CU as Customers
    FE->>ID: POST /api/v1/register {name,email,password}
    ID->>ID: tx: create user (hashed password), assign customer role
    ID-->>FE: 201 + user DTO
    ID->>CU: UserRegistered(userId, name, email) [event]
    CU->>CU: create customer profile
```

- One transaction in Identity. Profile creation happens via event in the same request (in-process).
- If profile creation fails, compensation: log + retry (outbox later); do not roll back the already-committed identity row.
- Admin accounts are created by an admin-only endpoint or console command, never via public registration.

### 6.2 Product browsing

- Read-only path: `GET /api/v1/products` → Catalog `ListProducts` query.
- Availability badges require `GetAvailability(variantIds)` batched through Inventory's interface; **no join** to `stock_items`.
- Product images resolved by a storage port (URL generation), not by storing absolute URLs in the domain.
- No cross-module writes; cheap to cache later.

### 6.3 Adding a product variant to cart

```
Cart::AddItem
  1. validate quantity > 0
  2. CatalogPriceProvider.getSellableVariant(variantId) -> DTO (active, not archived)
  3. tx: upsert cart_item(cartId, variantId, qty), unique(cart_id, variant_id)
  4. return advisory cart totals (Catalog prices, may be stale)
```

- No stock reservation at add time. Availability can change between cart and checkout; checkout re-validates.
- If the variant was archived, the ACL returns "not sellable" and the item is rejected; existing cart items are flagged stale at checkout rather than silently dropped.

### 6.4 Checkout and order placement

The most important workflow; it is the only place where all contexts meet.

```mermaid
sequenceDiagram
    participant FE as Frontend
    participant OR as Ordering
    participant CA as Catalog
    participant CU as Customers
    participant PR as Promotions
    participant IN as Inventory
    participant DB as MySQL
    participant PA as Payments

    FE->>OR: POST /checkout {cartId, addressId, couponCode?, idempotencyKey}
    OR->>OR: reject duplicate idempotencyKey
    OR->>CA: snapshot prices/names/SKUs for cart items
    OR->>CU: address snapshot
    OR->>PR: CalculateDiscount(code, subtotal)
    OR->>OR: compute totals server-side
    OR->>DB: BEGIN
    OR->>IN: ReserveStock(variants, TTL) [same transaction]
    OR->>DB: INSERT order + order_items + idempotency + redemption
    OR->>DB: COMMIT
    OR->>PA: CreatePayment(orderId, amount) [after commit]
    PA-->>OR: payment intent / client secret
    OR-->>FE: 201 order + payment instructions
```

- **Idempotency:** `checkout_requests` has a unique key per `(user_id, idempotency_key)`. A retry returns the existing order instead of creating another.
- **Price authority:** only Catalog prices count; cart totals are advisory. Totals are recomputed even if the frontend sends them.
- **Failure before commit:** rollback, no order, no reservation.
- **Failure after commit but before payment:** order stays `Pending`, reservation alive with TTL; a scheduled job expires it and cancels the order. Never create the order and skip payment silently.

### 6.5 Stock reservation

Two viable implementations; choose **conditional update** first, row locking if the team prefers explicit reads:

```sql
UPDATE stock_items
   SET reserved = reserved + :qty
 WHERE variant_id = :id
   AND on_hand - reserved >= :qty;
```

- If affected rows = 0 → `InsufficientStock`; checkout stops before order creation.
- Alternative: `SELECT ... FOR UPDATE` on the `stock_items` row, then write. Clearer, slightly more locking.
- Reservations have `expires_at`; a scheduled command releases expired ones and emits `ReservationExpired`, which Ordering uses to cancel `Pending` orders.
- Release paths: payment failure, order cancellation, expiry, manual admin action. All call `ReleaseReservation(reference)`, which is idempotent by reference.

### 6.6 Payment success and failure

```mermaid
sequenceDiagram
    participant PSP as Payment provider
    participant PA as Payments
    participant OR as Ordering
    participant IN as Inventory
    PSP->>PA: signed webhook (event id)
    PA->>PA: tx: verify signature, dedupe event id, update payment status
    alt captured
        PA->>OR: PaymentCaptured(orderId, paymentId)
        OR->>OR: Pending -> Paid
    else failed
        PA->>OR: PaymentFailed(orderId, reason)
        OR->>OR: Pending -> Cancelled
        OR->>IN: ReleaseReservation(orderId)
    end
```

- Webhook handling is idempotent using the provider's event id (unique column). Retries are harmless.
- The PSP is never the source of truth for order state: it publishes a fact, Ordering decides the transition.
- If the consumer handler fails, retry from an outbox/queue; do not roll back the payment record.

### 6.7 Order cancellation

- Allowed from `Pending` (no money taken) and, by explicit policy, from `Paid` (refund required).
- Actions: guard state transition → emit `OrderCancelled` → Inventory releases reservation → Payments refunds if captured → customer notified (deferred module).
- Cancellation is idempotent: repeated requests on an already-cancelled order return the same result.
- Fulfilment-started orders require the deferred Returns context; do not invent that flow now.

### 6.8 Refund handling

- Ordering calls `Payments::RefundPayment(orderId, amount, reason)`.
- Payments validates `amount ≤ captured − already refunded`, calls PSP **outside** the DB transaction, then records the `refund` and publishes `RefundCompleted`.
- Ordering transitions `Paid → Refunded` only after `RefundCompleted`.
- v1 assumption: full refunds only. Schema allows partial refunds; the UI/policy can wait.
- Failure: keep order `Paid`, record attempt, alert for reconciliation — never mark refunded optimistically.

## 7. Stock reservation

(Detailed above in 6.5; summarised here for quick reference.)

- Ownership: Inventory only. No other module writes `stock_items` or `stock_reservations`.
- Concurrency: atomic conditional update or row lock — never read-then-write without protection.
- TTL: configurable (assumed 15 minutes), released by a scheduled task.
- Consistency: reservation and order are committed in one DB transaction (same database), so there is no distributed saga in v1.
- When Redis/queue arrive: keep the same `ReserveStock` port; only the implementation changes.

## 8. Introducing modules gradually

Phase 1 need not create all eight modules. A pragmatic order:

1. **Identity + Catalog** (foundation, read paths).
2. **Cart + Inventory** (add-to-cart and availability).
3. **Ordering + Payments** (checkout, the risky path).
4. **Promotions** (optional for launch).
5. **Customers** profile enrichment; **Notifications**, **Fulfilment** later.

Each phase must add its architecture tests at the same time. A module without boundary tests is not a module, just a folder.
