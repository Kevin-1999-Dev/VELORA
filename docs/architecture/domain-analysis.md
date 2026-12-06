# Domain Analysis

> Status: **Design proposal — awaiting review**.

## 1. Why start here

Module boundaries are only meaningful if they follow business responsibilities. This document analyses the VELORA domain first using DDD classification, then derives vocabulary, rules and workflows. The resulting boundaries are formalised in [bounded-contexts.md](bounded-contexts.md).

## 2. Subdomain classification

DDD classifies subdomains by *business value*, not by technical convenience.

| Subdomain | Classification | Why |
|---|---|---|
| Catalog (products, categories, variants, images) | **Core** | For a clothing/shoes retailer the product model *is* the business: variant combinations (size × color), SKUs, imagery and merchandising directly drive conversion. This is where VELORA will differentiate (fit information, collections, lookbooks). We should own this model rather than buy it. |
| Ordering (cart, checkout, orders) | **Core** | The order is the centre of the transaction. Its state machine, price snapshots and invariants define how money is made. Getting this wrong creates revenue leaks and unrecoverable data problems. |
| Inventory (stock, reservations) | **Core** | Apparel has high SKU counts and variant-level scarcity. Overselling and stock inaccuracy are visible, expensive failures. Stock rules are specific to VELORA's operations, so this is not generic. |
| Promotions (coupons, discounts) | **Supporting** | Important for growth, but the rules are well-understood and follow common retail patterns. It supports the core without defining it. Buy/standardise where sensible, but keep the rule engine ours initially. |
| Identity & Access (customers, admins, roles) | **Supporting** | Necessary and has real business rules (who may see/change what), but authentication mechanics are commodity. The *authorization model* is supporting; issuing tokens is generic. |
| Customers (profiles, addresses) | **Supporting** | Address book and customer data support checkout and service. Rules are mostly standard CRM rules. |
| Payments (PSP integration, captures, refunds) | **Supporting** with a **Generic** adapter | Payment *policy* (when to capture, refund rules) is supporting; the PSP SDK, card tokenisation and webhook verification are generic infrastructure behind a port. |
| Fulfilment / shipping | **Supporting (deferred)** | Rates, carriers, tracking and delivery states are more than generic, but requirements are unknown. Defer the module; keep an extension point. |
| Notifications | **Generic (deferred)** | Email/SMS/Push delivery is commodity. Subscribe to domain events; do not put notification logic in core modules. |
| File/image storage | **Generic** | Object storage is an infrastructure detail behind a port; not a domain concept. |
| Tax calculation | **Generic / external (deferred)** | Can be delegated to a tax provider once jurisdictions are known. |
| Audit / activity log | **Generic** | Cross-cutting infrastructure, not a business capability. |

**Why not more modules?** Classification is about value, not about making a folder per noun. `Sizes` and `Colors` are attributes of a variant, not subdomains. `Cart` is currently folded into the Ordering *context* but may become its own module if traffic or lifecycle diverges (see [modular-monolith.md](modular-monolith.md#3-module-catalog)).

## 3. Main business capabilities

```mermaid
flowchart LR
    subgraph Discovery["Discovery & merchandising"]
        C1[Manage categories]
        C2[Manage products & variants]
        C3[Manage product images]
    end
    subgraph Commerce["Commerce"]
        C4[Register & authenticate]
        C5[Manage cart]
        C6[Checkout]
        C7[Place & track orders]
    end
    subgraph Operations["Operations"]
        C8[Manage stock & reservations]
        C9[Take & refund payments]
        C10[Apply coupons]
        C11[Manage customer profiles]
        C12[Admin access control]
    end
    Discovery --> Commerce --> Operations
```

## 4. Ubiquitous language (use these terms everywhere)

| Term | Meaning | Do not use |
|---|---|---|
| **Product** | Sellable concept (e.g. "Runner Tee") | "Item" (ambiguous) |
| **Variant** | Concrete sellable SKU: product + size + color | "Product" when a SKU is meant |
| **SKU** | Unique stock-keeping identifier per variant | "Code" |
| **Category** | Merchandising grouping; may be hierarchical | "Tag" |
| **Stock item** | Inventory record for one variant | "Product" |
| **Available quantity** | `on_hand - reserved` | "Stock" (ambiguous) |
| **Reservation** | Temporary claim of available stock for a cart/order, with expiry | "Hold" (pick one word) |
| **Cart** | Customer's or guest's in-progress selection | "Basket" |
| **Order** | Immutable-after-placement record of a purchase | "Transaction" |
| **Order item** | Snapshot of a variant (name, SKU, price) at purchase time | "Cart item" |
| **Payment** | Money movement captured for an order | "Transaction" (too broad) |
| **Refund** | Return of all/part of a captured payment | "Reverse payment" |
| **Coupon** | Code with rules that grants a discount | "Promo" / "Discount" (discount is the effect) |
| **Redemption** | Single use of a coupon by an order | "Usage" |
| **Customer** | Person with a customer role and profile | "User" (identity concept) |
| **Admin** | Person with administrative role(s) | "Backend user" |

Language boundaries matter: "Product" in Catalog means a merchandising object; "product name" in Ordering means a *snapshot string*. That difference is exactly why they are separate contexts.

## 5. Important business rules

### Catalog
- A variant belongs to exactly one product; a product has one or more variants.
- `SKU` is globally unique; `(product_id, size, color)` is unique.
- Publishing/unpublishing a product changes what customers can see, but **must not** alter existing order snapshots.
- Brand name and slug are unique; a product references a brand by `brand_id`, not by a free-text brand string.
- Prices are positive integers in minor units plus a currency code.

### Inventory
- Available quantity = on-hand − reserved; it can never be negative.
- Reservations expire after a configured TTL; expired reservations release stock.
- A reservation is created for a specific cart or order reference, not for a customer name.
- Stock movements are append-only; corrections are new movements, never edits.

### Cart
- A cart item references a variant and a positive quantity.
- Adding to cart does **not** reserve stock (assumption; confirm).
- Cart prices are advisory only — checkout recalculates authoritative prices.

### Ordering
- An order has an immutable snapshot of line names, SKUs, prices, totals and destination address.
- Totals are recomputed from authoritative data at checkout, never trusted from the client.
- Order state transitions are finite and one-directional (see below).
- Checkout is idempotent: repeated requests with the same idempotency key cannot create two orders.

**Order state machine (proposed):**

```mermaid
stateDiagram-v2
    [*] --> Pending: checkout created
    Pending --> Paid: payment captured
    Pending --> Cancelled: payment failed / timeout
    Paid --> Fulfilling: fulfilment started (deferred)
    Paid --> Refunded: full refund
    Fulfilling --> Completed
    Fulfilling --> Refunded: partial/full refund after fulfilment
    Cancelled --> [*]
    Completed --> [*]
    Refunded --> [*]
```

### Payments
- A payment is linked to exactly one order; multiple attempts may exist for one order.
- External webhook events are idempotent by provider event id.
- Capture happens only after the order is committed; refund requires a captured payment.
- Refund amount cannot exceed the captured amount minus prior refunds.

### Promotions
- A coupon has validity window, usage limit, minimum order value and either percentage or fixed discount.
- Percentage discounts have a maximum cap.
- Stacking rules are undefined — assume **one coupon per order** until confirmed.
- A coupon can be redeemed at most once per order (unique constraint + redemption record).

### Customers & Identity
- Each account has exactly one role (`admin` or `user`); an admin who also needs customer access uses a separate account.
- Authorization is role/permission based, never inferred from an email domain.
- Addresses are snapshots on order; later address edits must not change past orders.
- PII is minimised and never logged in plain text.

## 6. Main business workflows (high level)

Detailed sequences, transaction boundaries and failure handling are in the workflow section of [modular-monolith.md](modular-monolith.md#6-cross-module-workflows).

1. **Registration** → create identity → assign `user` role → create customer profile → send verification.
2. **Browsing** → list categories/products → filter by variant availability → product detail with images.
3. **Cart** → add variant → validate it is sellable → cart totals are advisory.
4. **Checkout** → re-price → validate coupon → reserve stock → create order → capture payment → clear cart.
5. **Payment events** → webhook → payment state → order state transition → stock release/refund as needed.
6. **Cancellation / refund** → policy check → release reservation or refund captured money → record audit trail.

## 7. Missing and ambiguous requirements

These need your decision. Each has a direct architectural consequence.

| # | Question | Why it matters | Proposed default until decided |
|---|---|---|---|
| 1 | Guest checkout allowed? | Changes whether carts/orders require `user_id` and how identity/customer modules are coupled. | No guest checkout. |
| 2 | One warehouse or multiple locations? | Inventory aggregate key changes from `variant_id` to `(variant_id, location_id)`. | Single warehouse. |
| 3 | Single currency or multi-currency? | Money value object and price storage need currency; FX rules need a service. | Single currency, but store currency code. |
| 4 | Who sets prices — Catalog or Promotions? | Determines where the authoritative price lives. | Catalog owns price; Promotions computes adjustment. |
| 5 | Can coupons stack? Are there automatic promotions? | Changes the discount engine and order total calculation. | One coupon per order; no automatic promos. |
| 6 | Tax inclusive or exclusive? Which jurisdictions? | Affects totals and whether a tax provider is needed. | Prices tax-exclusive; no tax calculation in v1. |
| 7 | Shipping cost and carrier integration? | New Fulfilment context, rates, tracking, order states. | Defer; store shipping as a flat amount. |
| 8 | Payment provider and capture mode (automatic/manual)? | Defines payment states and webhook handling. | Automatic capture, single PSP behind a port. |
| 9 | Return/RMA policy and partial refunds? | New aggregate and order states. | Full refund only in v1; design allows partial. |
| 10 | Admin permission granularity (super admin vs staff)? | Roles table vs roles+permissions tables. | Two roles now; permissions table deferred. |
| 11 | Email verification required before purchase? | Identity workflow and middleware. | Not required in v1. |
| 12 | Product images: local disk or object storage? CDN? | Infrastructure port and URL generation. | Local disk behind a storage port; S3-compatible later. |
| 13 | Product attributes beyond size/color (material, fit, brand)? | Catalog schema and possibly an EAV design. | **Partly decided:** brand is now a first-class Catalog entity (`brands`); size/color remain strings; no EAV yet. |
| 14 | Do carts expire? Anonymous carts? | Cart schema, TTL jobs, guest token strategy. | 30-day expiry; authenticated carts only. |
| 15 | Inventory reservation TTL? | Concurrency and release job. | 15 minutes, configurable. |

**Rule:** when an answer changes a bounded context's ownership or invariants, update this document and `bounded-contexts.md` before writing code.
