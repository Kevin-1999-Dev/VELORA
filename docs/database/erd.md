# ERD (Preliminary)

> Status: **Design proposal — awaiting review**. No tables exist yet.
> Full column definitions and ownership: [database-design.md](database-design.md).

## 1. Diagram

```mermaid
erDiagram
    %% ---------- Identity & Access ----------
    ROLES ||--o{ USERS : "assigned to users"
    USERS ||--o{ PERSONAL_ACCESS_TOKENS : owns

    %% ---------- Customers ----------
    USERS ||..o| CUSTOMER_PROFILES : "identified by"
    USERS ||..o{ CUSTOMER_ADDRESSES : "address book"

    %% ---------- Catalog ----------
    BRANDS ||--o{ PRODUCTS : "groups products"
    CATEGORIES ||--o{ CATEGORIES : "parent of"
    CATEGORIES ||--o{ PRODUCTS : groups
    PRODUCTS ||--|{ PRODUCT_VARIANTS : "has variants"
    PRODUCTS ||--o{ PRODUCT_IMAGES : illustrated_by
    PRODUCT_VARIANTS ||--o{ PRODUCT_IMAGES : "optional variant image"

    %% ---------- Inventory ----------
    PRODUCT_VARIANTS ||..|| STOCK_ITEMS : "tracked as"
    STOCK_ITEMS ||--o{ STOCK_RESERVATIONS : reserved_by
    STOCK_ITEMS ||--o{ STOCK_MOVEMENTS : "ledger of"

    %% ---------- Cart ----------
    USERS ||..o| CARTS : "active cart"
    CARTS ||--|{ CART_ITEMS : contains
    PRODUCT_VARIANTS ||..o{ CART_ITEMS : "selected as"

    %% ---------- Ordering ----------
    USERS ||..o{ ORDERS : places
    ORDERS ||--|{ ORDER_ITEMS : contains
    PRODUCT_VARIANTS ||..o{ ORDER_ITEMS : "snapshotted as"
    USERS ||..o{ CHECKOUT_REQUESTS : "idempotency for"

    %% ---------- Payments ----------
    ORDERS ||..o{ PAYMENTS : paid_by
    PAYMENTS ||--o{ PAYMENT_ATTEMPTS : attempted_via
    PAYMENTS ||--o{ REFUNDS : refunded_by

    %% ---------- Promotions ----------
    COUPONS ||--o{ COUPON_REDEMPTIONS : redeemed_in
    ORDERS ||..o{ COUPON_REDEMPTIONS : "uses coupon"

    USERS {
        bigint id PK
        string email UK
        bigint role_id FK
        string name
        string password
        enum status
        timestamp email_verified_at
    }
    ROLES {
        bigint id PK
        string name UK
    }
    PERSONAL_ACCESS_TOKENS {
        bigint id PK
        bigint tokenable_id
        string token UK
    }

    CUSTOMER_PROFILES {
        bigint id PK
        bigint user_id UK
        string phone
    }
    CUSTOMER_ADDRESSES {
        bigint id PK
        bigint user_id
        string line1
        string city
        char country_code
        boolean is_default_shipping
    }

    BRANDS {
        bigint id PK
        string name UK
        string slug UK
        boolean is_active
    }
    CATEGORIES {
        bigint id PK
        bigint parent_id FK
        string slug UK
        boolean is_active
    }
    PRODUCTS {
        bigint id PK
        bigint category_id FK
        bigint brand_id FK
        string slug UK
        enum status
    }
    PRODUCT_VARIANTS {
        bigint id PK
        bigint product_id FK
        string sku UK
        string size
        string color
        bigint price_minor
        char currency
    }
    PRODUCT_IMAGES {
        bigint id PK
        bigint product_id FK
        bigint variant_id FK
        string path
    }

    STOCK_ITEMS {
        bigint id PK
        bigint variant_id UK
        bigint on_hand
        bigint reserved
    }
    STOCK_RESERVATIONS {
        bigint id PK
        bigint variant_id
        bigint quantity
        enum reference_type
        bigint reference_id
        enum status
        datetime expires_at
    }
    STOCK_MOVEMENTS {
        bigint id PK
        bigint stock_item_id FK
        enum type
        int quantity
    }

    CARTS {
        bigint id PK
        bigint user_id
        string guest_token UK
        datetime expires_at
    }
    CART_ITEMS {
        bigint id PK
        bigint cart_id FK
        bigint variant_id
        int quantity
    }

    ORDERS {
        bigint id PK
        string order_number UK
        bigint user_id
        enum status
        bigint subtotal_minor
        bigint discount_minor
        bigint total_minor
        string shipping_name
        string shipping_line1
    }
    ORDER_ITEMS {
        bigint id PK
        bigint order_id FK
        bigint variant_id
        string product_name_snapshot
        string sku_snapshot
        bigint unit_price_minor
        int quantity
    }
    CHECKOUT_REQUESTS {
        bigint id PK
        bigint user_id
        string idempotency_key
        bigint order_id
    }

    PAYMENTS {
        bigint id PK
        bigint order_id
        string provider_payment_id UK
        enum status
        bigint amount_minor
        datetime captured_at
    }
    PAYMENT_ATTEMPTS {
        bigint id PK
        bigint payment_id FK
        string provider_event_id
        string status
    }
    REFUNDS {
        bigint id PK
        bigint payment_id FK
        bigint order_id
        bigint amount_minor
        string provider_refund_id UK
    }
    PAYMENT_WEBHOOK_EVENTS {
        bigint id PK
        string provider
        string event_id
        string event_type
    }

    COUPONS {
        bigint id PK
        string code UK
        enum type
        int value
        int used_count
        datetime ends_at
    }
    COUPON_REDEMPTIONS {
        bigint id PK
        bigint coupon_id FK
        bigint order_id
        bigint amount_minor
    }
```

## 2. Legend

| Notation | Meaning |
|---|---|
| Solid line (`--`) | FK **inside** one module — enforced by the database. |
| Dashed line (`..`) | Logical reference **across** modules — plain ID, no FK constraint. See [database-design.md](database-design.md#3-cross-module-references). |
| `PK` | Primary key. |
| `UK` | Unique key (single column; composite keys are listed in `database-design.md`). |
| `||`, `o{`, `|{` | One, zero-or-many, one-or-many respectively. |

## 3. Invariants the diagram cannot express

- `stock_items.reserved <= on_hand` and available quantity never negative.
- `UNIQUE(cart_id, variant_id)` and `UNIQUE(reference_type, reference_id, variant_id)` on reservations.
- `UNIQUE(user_id, idempotency_key)` on checkout requests — duplicate checkout protection.
- `UNIQUE(provider, event_id)` on webhook events — idempotent PSP callbacks.
- Order item fields ending in `_snapshot` are immutable after insertion.
- A coupon can be redeemed at most once per order (`UNIQUE(order_id, coupon_id)`).
- Refund amount ≤ captured amount − previous refunds.

## 4. Not shown (deferred)

`brands`, `attribute_definitions`, `reviews`, `wishlists`, `shipments`, `shipping_rates`, `tax_rates`, `notifications`, `audit_logs`, `returns`, `warehouses`, `store_locations`. Introduce only after the matching open requirement is resolved.
