# Bounded Contexts & Context Map

> Status: **Design proposal — awaiting review**.
> Domain classification and language: [domain-analysis.md](domain-analysis.md).

## 1. What a boundary means here

A bounded context owns a model, a vocabulary and a set of tables. The word "product" inside Catalog and the word "product" inside Ordering are **different models**: one is a live merchandising entity, the other is an immutable snapshot string. We do not share Eloquent models across these contexts.

Each context is implemented as one module (see [modular-monolith.md](modular-monolith.md)).

## 2. Context definitions

### 2.1 Identity & Access

- **Purpose:** know who the actor is and what they may do.
- **Responsibilities:** registration, credential verification, token issuance/revocation, role and permission assignment.
- **Concepts:** User, Credential, Role, Permission, Token.
- **Entities / VOs:** `User` (aggregate root), `Role`, `Permission`, `Email`, `HashedPassword`, `TokenAbility`.
- **Rules:** one shared user table; each account has exactly one role via `users.role_id`; admin privileges never inferred from request data; tokens are revocable.
- **Owns:** `users` (with `role_id`), `roles`, `permissions` (deferred), Sanctum `personal_access_tokens`.
- **Implemented:** `roles` (`admin`, `user`), `users.role_id`, `CreateRole` / `CreateUser` use cases, and the role/user seeders.
- **Relationships:** publishes `UserRegistered`, `UserDeleted`; exposes `AuthenticateUser`, `RegisterUser`, `AssignRole`, `IsUserAdmin` queries. Other contexts store plain `user_id` and ask Identity only when authorization is required.

### 2.2 Customers

- **Purpose:** maintain the customer's profile and delivery addresses.
- **Responsibilities:** profile CRUD, address book, default address selection.
- **Concepts:** Customer, Profile, Address.
- **Entities / VOs:** `CustomerProfile` (aggregate root keyed by `user_id`), `Address` (entity), `CountryCode`, `PhoneNumber`, `PostalCode`.
- **Rules:** a customer references an identity user but does not own it; address changes never rewrite order snapshots; at most one default shipping address.
- **Owns:** `customer_profiles`, `customer_addresses`.
- **Relationships:** reacts to `UserRegistered` to create a profile; exposes `GetAddressForOrder` query and `AddressSnapshot` DTO to Ordering.

### 2.3 Catalog

- **Purpose:** describe what VELORA sells.
- **Responsibilities:** brands, categories, products, variants, images, product lifecycle (draft → active → archived).
- **Concepts:** Brand, Product, Variant, SKU, Category, ProductImage, Price, Size, Color.
- **Entities / VOs:** `Brand` (aggregate root), `Product` (aggregate root), `Variant` (entity inside product aggregate), `Category` (aggregate root), `ProductImage`, `BrandName`, `Slug`, `Money`, `Sku`, `ProductStatus`.
- **Rules:** brand name and slug unique; slug generated from name; SKU unique; variant tuple unique; price positive; archiving does not delete historical data; images belong to product (and optionally a variant).
- **Owns:** `brands`, `categories`, `products` (with `brand_id`), `product_variants`, `product_images`. Deferred: `attribute_definitions`.
- **Implemented:** `brands` table and admin-only `CreateBrand` use case / `POST /api/v1/admin/brands`. No seeder.
- **Relationships:** publishes `ProductCreated`, `VariantPriceChanged`, `VariantArchived`, `ProductPublished`; exposes `GetSellableVariant`, `GetVariantPrice`, `ListProducts`. Ordering and Cart hold *snapshots*, not live references. Inventory keys stock by `variant_id` as a plain identifier.

### 2.4 Inventory

- **Purpose:** know how many units of each variant can be sold and reserve them safely.
- **Responsibilities:** stock ledger, available quantity, reservations, expiry, adjustments.
- **Concepts:** StockItem, Reservation, StockMovement, AvailableQuantity.
- **Entities / VOs:** `StockItem` (aggregate root keyed by `variant_id`), `Reservation` (entity), `StockMovement`, `Quantity`, `ReservationReference`, `ReservationStatus`.
- **Rules:** available = on_hand − reserved ≥ 0; append-only movements; reservation TTL; release on cancel/expiry/failure.
- **Owns:** `stock_items`, `stock_reservations`, `stock_movements`.
- **Relationships:** consumes `VariantCreated` from Catalog to create a stock item; consumes `OrderCancelled`, `PaymentFailed`, `OrderExpired` to release; exposes `ReserveStock`, `ReleaseReservation`, `GetAvailability`. Ordering calls these through an application port.

### 2.5 Cart

- **Purpose:** hold a customer's in-progress selection.
- **Responsibilities:** add/remove/update items, advisory totals, cart expiry.
- **Concepts:** Cart, CartItem, GuestToken.
- **Entities / VOs:** `Cart` (aggregate root), `CartItem`, `Quantity`, `CartToken`.
- **Rules:** one active cart per authenticated user; unique `(cart_id, variant_id)`; quantities positive; no stock reservation at this stage; cart is cleared after a successful order.
- **Owns:** `carts`, `cart_items`.
- **Relationships:** asks Catalog `GetSellableVariant` through an ACL (accepts a DTO, never an Eloquent model); emits `CartCleared`. Ordering reads the cart through `GetCartForCheckout` and clears it after commit.

> **Note:** Cart is a *thin* context. If the team wants fewer modules in phase 1, folding it into Ordering is acceptable — but keep `Cart` as a separate aggregate and namespace so it can be extracted later without rewriting order logic.

### 2.6 Ordering

- **Purpose:** turn a cart into an order and own the order lifecycle.
- **Responsibilities:** checkout orchestration, price recalculation, order creation, state machine, cancellation, order history.
- **Concepts:** Order, OrderItem, PriceSnapshot, AddressSnapshot, IdempotencyKey, OrderStatus.
- **Entities / VOs:** `Order` (aggregate root), `OrderItem`, `Money`, `AddressSnapshot`, `OrderNumber`, `IdempotencyKey`.
- **Rules:** snapshots immutable after placement; totals computed server-side; state transitions guarded; checkout idempotent; address and variant data copied, not referenced.
- **Owns:** `orders`, `order_items`, `checkout_idempotency` (or an `checkout_requests` table).
- **Relationships:** consumes Catalog/Customers/Promotions DTOs at checkout; calls Inventory reserve; calls Payments create-payment through ports; publishes `OrderPlaced`, `OrderPaid`, `OrderCancelled`, `OrderRefunded`, `OrderExpired`. This is the main **orchestrator** context — see the coupling warning below.

### 2.7 Payments

- **Purpose:** move money for an order and record the result.
- **Responsibilities:** payment intent creation, webhook verification, capture/failure recording, refunds, reconciliation-ready records.
- **Concepts:** Payment, PaymentAttempt, Capture, Refund, PSP, WebhookEvent.
- **Entities / VOs:** `Payment` (aggregate root), `Refund`, `PaymentAttempt`, `Money`, `ProviderReference`, `PaymentStatus`.
- **Rules:** idempotent webhooks; refund ≤ captured − refunded; external calls outside DB transactions; secrets never stored in domain objects; provider details behind a `PaymentGateway` port.
- **Owns:** `payments`, `payment_attempts`, `refunds`, `payment_webhook_events`.
- **Relationships:** consumes `OrderPlaced` (or an explicit command from Ordering) to create a payment; publishes `PaymentCaptured`, `PaymentFailed`, `RefundCompleted`; exposes `CreatePayment`, `RefundPayment`, `GetPaymentStatus`.

### 2.8 Promotions

- **Purpose:** decide whether a coupon grants a discount and how much.
- **Responsibilities:** coupon definition, validity, usage limits, discount calculation, redemption recording.
- **Concepts:** Coupon, Discount, Redemption, PromotionWindow.
- **Entities / VOs:** `Coupon` (aggregate root), `Redemption`, `Money`, `Percentage`, `CouponCode`, `DiscountResult`.
- **Rules:** one coupon per order (assumed); validity window; min order value; cap on percentage discounts; unique redemption per order.
- **Owns:** `coupons`, `coupon_redemptions`.
- **Relationships:** exposes `ValidateCoupon`, `CalculateDiscount` returning a value object; consumes `OrderPlaced`/`OrderCancelled` to increment/release usage counters.

### 2.9 Deferred contexts

These are recognised but intentionally not implemented yet:

| Context | Trigger to introduce |
|---|---|
| Fulfilment / Shipping | When shipping rates, carriers, tracking or partial fulfilment are required. |
| Notifications | When the first email/SMS is needed; subscribe to events, no domain logic. |
| Returns / RMA | When returns require a return shipment or restocking beyond a refund. |
| Tax | When multiple jurisdictions or tax-inclusive pricing appear. |
| Reporting / Analytics | When dashboards need denormalised read models; use projections, never query other modules' tables. |

## 3. Context map

```mermaid
flowchart LR
    ID["Identity & Access"] 
    CU["Customers"]
    CA["Catalog"]
    IN["Inventory"]
    CA_RT["Cart"]
    OR["Ordering"]
    PA["Payments"]
    PR["Promotions"]

    ID -->|"UserRegistered (event)"| CU
    ID -->|"auth:sanctum + policies (ACL)"| OR
    ID -->|"auth:sanctum"| CA_RT

    CA -->|"VariantCreated / PriceChanged (events)"| IN
    CA -->|"GetSellableVariant (ACL query)"| CA_RT
    CA -->|"price + name snapshot (ACL query)"| OR

    CU -->|"AddressSnapshot (ACL query)"| OR

    CA_RT -->|"GetCartForCheckout (ACL query)"| OR
    OR -->|"ReserveStock / ReleaseReservation (command)"| IN
    OR -->|"CalculateDiscount (ACL query)"| PR
    OR -->|"CreatePayment (command)"| PA

    IN -->|"ReservationExpired (event)"| OR
    PA -->|"PaymentCaptured / PaymentFailed (events)"| OR
    PA -->|"RefundCompleted (event)"| OR
    PR -->|"OrderPlaced / OrderCancelled (events, usage counters)"| PR
```

Solid arrows are synchronous calls through public application interfaces; labelled event arrows are asynchronous/in-process events. The self-loop on Promotions is usage accounting fed by order events.

## 4. Relationship patterns used

| Pattern | Used for | Reason |
|---|---|---|
| **Published Language** (domain events with stable DTOs) | Catalog → Inventory, Payments → Ordering, Identity → Customers | Producer owns the fact; consumers react without knowing producer internals. |
| **Anti-corruption layer (ACL)** | Cart/Ordering → Catalog, Ordering → Customers/Promotions | Translates another context's model into local value objects; prevents foreign vocabulary leaking in. |
| **Open Host Service / application interface** | Inventory reserve, Payments create/refund, Promotions validate | Explicit commands with typed inputs/outputs; no shared models. |
| **Conformist** | Generic providers (PSP SDK, mail, storage) | We adapt to them; no attempt to change their model. |
| **Shared Kernel** | `Shared\Domain\Money`, `Id`, `Uuid`, `Clock` | Only universal primitives; **never** entities or aggregates. |

## 5. Coupling risks and mitigations

| Risk | Why it happens | Mitigation |
|---|---|---|
| **Ordering becomes a god module** | It orchestrates five contexts at checkout. | Keep orchestration in a single Application use case (`PlaceOrder`) that only calls ports; no business rules leak into it. Move per-context rules back to their owners. |
| **Runtime coupling at checkout** | Checkout fails if Catalog/Inventory/Promotions/Payments are down. | Acceptable in a monolith (same process). Use ports so each call can later become a queue message; add timeouts and explicit failure states. |
| **Event storms / hidden flows** | Many events make behaviour hard to follow. | Events carry facts, never commands; name in past tense; document each event's consumers; use in-process dispatch first. |
| **Shared kernel creep** | Team starts sharing Eloquent models "just for a join". | Architecture test forbids `Modules\*` classes importing another module's `Infrastructure`, plus code review. Snapshots/DTOs instead. |
| **Duplicate source of truth for price** | Cart price vs Catalog price vs order price. | Catalog is authoritative; cart price advisory; order price snapshot. This is a rule, not a convention. |
| **Stock oversell** | Concurrent checkouts read the same availability. | Atomic conditional update or row lock in Inventory; see [modular-monolith.md](modular-monolith.md#7-stock-reservation). |
| **Cross-module DB joins** | Convenient SQL across tables owned by different modules. | No cross-module foreign keys; repository queries stay inside the owning module. Reporting uses projections later. |

## 6. Communication summary

```mermaid
sequenceDiagram
    participant O as Ordering (PlaceOrder)
    participant C as Catalog
    participant P as Promotions
    participant I as Inventory
    participant Pay as Payments

    O->>C: GetVariantPrice(snapshot) via ACL
    C-->>O: VariantPriceDTO
    O->>P: CalculateDiscount(code, subtotal)
    P-->>O: DiscountResult
    O->>I: ReserveStock(variant, qty, orderRef, TTL)
    I-->>O: Reservation
    Note over O: DB transaction: order + items + reservation marker
    O->>Pay: CreatePayment(orderId, amount)
    Pay-->>O: PaymentIntent
    Note over O: external call AFTER commit; compensate on failure
```

The same flow, with exact transaction boundaries and failure branches, is specified in the cross-module workflow section of [modular-monolith.md](modular-monolith.md#6-cross-module-workflows).
