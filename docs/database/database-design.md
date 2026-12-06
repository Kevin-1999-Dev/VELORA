# Database Design (Preliminary)

> Status: **Design proposal — awaiting review**. **No migrations or tables have been created.**
> Visual companion: [erd.md](erd.md).

## 1. Principles

- One MySQL database; every table has **one owning module**.
- **No foreign keys across module boundaries.** Cross-module references are plain typed IDs (`bigint unsigned`) and the owning module is consulted through its public interface when the reference must be validated.
- Foreign keys *inside* a module are allowed and encouraged (they express aggregate structure).
- Money: `BIGINT` minor units + `CHAR(3)` currency code. Never `FLOAT`/`DOUBLE`.
- Time: `TIMESTAMP`/`DATETIME` in UTC; `created_at`/`updated_at` on all mutable tables.
- Soft deletes only where explicitly needed (products/categories yes; payments no — financial records are immutable).
- Deleted/expired data is archived by a job later; v1 simply marks status.

## 2. Table ownership

| Module | Tables |
|---|---|
| Identity | `users` (with `role_id`), `roles`, `permissions` (deferred), `personal_access_tokens` (Sanctum) |
| Customers | `customer_profiles`, `customer_addresses` |
| Catalog | `brands`, `categories`, `products`, `product_variants`, `product_images` |
| Inventory | `stock_items`, `stock_reservations`, `stock_movements` |
| Cart | `carts`, `cart_items` |
| Ordering | `orders`, `order_items`, `checkout_requests` |
| Payments | `payments`, `payment_attempts`, `refunds`, `payment_webhook_events` |
| Promotions | `coupons`, `coupon_redemptions` |
| Framework | `migrations`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `sessions` |

Framework tables are not owned by a business module; no module may write to another's business table.

## 3. Cross-module references

These are stored as plain IDs with an index, intentionally without FK constraints:

| Table | Column | Refers to (owner) | Why no FK |
|---|---|---|---|
| `customer_profiles` | `user_id` | Identity | Different lifecycle; Identity may be extracted |
| `customer_addresses` | `user_id` | Identity | Same |
| `stock_items` | `variant_id` | Catalog | Inventory owns its own aggregate; catalog deletion handled by events |
| `stock_reservations` | `variant_id` | Catalog | Same; plus `reference_id` to Cart/Order |
| `carts` | `user_id` | Identity | Nullable for future guest carts |
| `cart_items` | `variant_id` | Catalog | Stale variants handled at checkout, not by cascade |
| `orders` | `user_id` | Identity | Order must survive identity changes |
| `order_items` | `variant_id` | Catalog | Historical reference; name/SKU/price are snapshotted |
| `payments` | `order_id` | Ordering | Payments must not depend on order table existence |
| `refunds` | `order_id` | Ordering | Same |
| `coupon_redemptions` | `order_id`, `user_id` | Ordering/Identity | Usage accounting |

**Trade-off accepted:** losing database-enforced referential integrity across contexts. In return we get independent table ownership, no cross-module migration ordering problem, and snapshots that survive deletions. Compensating controls: validate IDs through the owning module's interface at write time, and a periodic consistency report (deferred).

## 4. Identity & Access

### `users`
| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | |
| `name` | varchar(255) | |
| `email` | varchar(255) | **UNIQUE**, case-insensitive collation |
| `role_id` | bigint unsigned | **FK → roles** (Identity-internal), required |
| `email_verified_at` | timestamp NULL | |
| `password` | varchar(255) | hashed |
| `status` | enum('active','suspended') | default `active` |
| `remember_token` | varchar(100) NULL | |
| `timestamps` | | |

Indexes: `UNIQUE(email)`, `INDEX(role_id)`, `INDEX(status)`.

### `roles`
`id`, `name` **UNIQUE** (`admin`, `user`), `display_name`, `timestamps`.

### `permissions` / `permission_role` / `role_user`
Deferred. Phase 1 uses `roles` + `users.role_id` only (see [ADR 0001](../architecture/adr/0001-user-role-model.md)). Design if needed later: `permissions(id, name UNIQUE, description)`, `role_permission(role_id, permission_id)` with composite PK, and `role_user(user_id, role_id)` if multiple roles per account ever become a requirement.

### `personal_access_tokens`
Sanctum's standard table (owned by Identity, created by Sanctum's migration).

## 5. Customers

### `customer_profiles`
`id` PK, `user_id` bigint unsigned **UNIQUE**, `phone` varchar(30) NULL, `date_of_birth` date NULL, `timestamps`.

### `customer_addresses`
`id` PK, `user_id` bigint unsigned, `label` varchar(50) NULL, `recipient_name` varchar(255), `phone` varchar(30), `line1` varchar(255), `line2` varchar(255) NULL, `city` varchar(100), `state` varchar(100) NULL, `postal_code` varchar(20), `country_code` char(2), `is_default_shipping` boolean default false, `is_default_billing` boolean default false, `timestamps`.

Indexes: `INDEX(user_id)`, partial/filtered unique on `(user_id, is_default_shipping)` where true (MySQL 8: use a generated column or enforce in the domain — document the choice at implementation).

## 6. Catalog

### `brands`
`id` PK, `name` varchar(100) **UNIQUE**, `slug` varchar(100) **UNIQUE** (generated from name, lowercase), `description` text NULL, `is_active` boolean default true, `timestamps`. Indexes: `UNIQUE(name)`, `UNIQUE(slug)`. Created through the admin-only `POST /api/v1/admin/brands` endpoint; no seeder.

### `categories`
`id` PK, `parent_id` bigint unsigned NULL **FK self**, `name` varchar(255), `slug` varchar(255) **UNIQUE**, `description` text NULL, `is_active` boolean default true, `sort_order` int default 0, `timestamps`. Index: `(parent_id, is_active)`.

### `products`
`id` PK, `category_id` bigint unsigned NULL **FK → categories**, `brand_id` bigint unsigned NULL **FK → brands**, `name` varchar(255), `slug` varchar(255) **UNIQUE**, `description` longtext NULL, `status` enum('draft','active','archived') default 'draft', `timestamps`. Indexes: `UNIQUE(slug)`, `INDEX(category_id, status)`, `INDEX(brand_id)`, `INDEX(status)`. The earlier `brand` string was replaced by the Catalog-internal `brand_id` FK when `brands` was introduced.

### `product_variants`
`id` PK, `product_id` bigint unsigned NOT NULL **FK → products (ON DELETE CASCADE)**, `sku` varchar(100) **UNIQUE**, `size` varchar(50) NULL, `color` varchar(50) NULL, `price_minor` bigint unsigned NOT NULL, `compare_at_price_minor` bigint unsigned NULL, `currency` char(3) default 'USD', `is_active` boolean default true, `timestamps`.

Constraints: `UNIQUE(product_id, size, color)`, `CHECK (price_minor > 0)`. Index: `INDEX(product_id, is_active)`.

`size`/`color` are simple strings in v1 (unresolved requirement #13). If structured attributes are needed later, add `variant_attributes(variant_id, attribute, value)` owned by Catalog rather than converting to EAV now.

### `product_images`
`id` PK, `product_id` FK → products, `variant_id` NULL (module-internal FK → variants), `path` varchar(512), `alt_text` varchar(255) NULL, `sort_order` int default 0, `is_primary` boolean default false, `timestamps`. Index: `(product_id, sort_order)`.

## 7. Inventory

### `stock_items`
`id` PK, `variant_id` bigint unsigned **UNIQUE** (plain ID, no FK), `on_hand` int unsigned default 0, `reserved` int unsigned default 0, `reorder_level` int unsigned default 0, `timestamps`. `CHECK (reserved <= on_hand)`.

### `stock_reservations`
`id` PK, `variant_id` bigint unsigned, `quantity` int unsigned, `reference_type` enum('cart','order'), `reference_id` bigint unsigned, `status` enum('active','released','expired','consumed') default 'active', `expires_at` datetime, `timestamps`.

Indexes: `INDEX(variant_id, status)`, `INDEX(expires_at, status)`, `UNIQUE(reference_type, reference_id, variant_id)` — ensures one reservation per reference/variant.

### `stock_movements`
`id` PK, `stock_item_id` FK → stock_items, `type` enum('inbound','sale','adjustment','reservation','release'), `quantity` int (signed), `reference_type` varchar(50) NULL, `reference_id` bigint NULL, `note` varchar(255) NULL, `created_at`. Append-only. Index: `(stock_item_id, created_at)`.

## 8. Cart

### `carts`
`id` PK, `user_id` bigint unsigned NULL, `guest_token` varchar(64) NULL **UNIQUE** (future guest support), `expires_at` datetime NULL, `timestamps`. Indexes: `UNIQUE(user_id)` where authenticated (enforce via generated column or application rule), `INDEX(expires_at)`.

### `cart_items`
`id` PK, `cart_id` FK → carts **ON DELETE CASCADE**, `variant_id` bigint unsigned, `quantity` int unsigned, `timestamps`. `UNIQUE(cart_id, variant_id)`, `CHECK (quantity > 0)`.

No price column: cart totals are advisory and always recalculated from Catalog.

## 9. Ordering

### `orders`
| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | |
| `order_number` | varchar(32) **UNIQUE** | human-readable, generated |
| `user_id` | bigint unsigned | plain ID |
| `status` | enum('pending','paid','fulfilling','completed','cancelled','refunded') | default `pending` |
| `currency` | char(3) | |
| `subtotal_minor` | bigint unsigned | |
| `discount_minor` | bigint unsigned default 0 | |
| `shipping_minor` | bigint unsigned default 0 | |
| `tax_minor` | bigint unsigned default 0 | |
| `total_minor` | bigint unsigned | |
| `coupon_code` | varchar(50) NULL | snapshot |
| `shipping_name`, `shipping_phone`, `shipping_line1`, `shipping_line2`, `shipping_city`, `shipping_state`, `shipping_postal_code`, `shipping_country_code` | varchar | **address snapshot** |
| `placed_at` | datetime NULL | |
| `timestamps` | | |

Indexes: `UNIQUE(order_number)`, `INDEX(user_id, status)`, `INDEX(status, created_at)`, `INDEX(placed_at)`.

No FK to `customer_addresses` — the address is copied so later edits cannot rewrite history.

### `order_items`
`id` PK, `order_id` FK → orders **ON DELETE RESTRICT**, `variant_id` bigint unsigned (plain), `product_name_snapshot` varchar(255), `variant_name_snapshot` varchar(255), `sku_snapshot` varchar(100), `unit_price_minor` bigint unsigned, `quantity` int unsigned, `line_total_minor` bigint unsigned, `timestamps`. Index: `INDEX(order_id)`.

This is the **price snapshot** requirement: changing a Catalog price never changes an existing order.

### `checkout_requests`
`id` PK, `user_id` bigint unsigned, `idempotency_key` varchar(64), `order_id` NULL, `status` enum('in_progress','completed','failed'), `timestamps`. `UNIQUE(user_id, idempotency_key)`. Guards against duplicate checkout on retries.

## 10. Payments

### `payments`
`id` PK, `order_id` bigint unsigned (plain), `provider` varchar(50), `provider_payment_id` varchar(255) NULL **UNIQUE**, `status` enum('requires_payment','processing','captured','failed','canceled'), `amount_minor` bigint unsigned, `currency` char(3), `method` varchar(50) NULL, `captured_at` datetime NULL, `timestamps`. Indexes: `INDEX(order_id)`, `UNIQUE(provider, provider_payment_id)`.

### `payment_attempts`
`id` PK, `payment_id` FK → payments, `provider_event_id` varchar(255) NULL, `status` varchar(50), `payload_redacted` json NULL, `created_at`. Append-only.

### `refunds`
`id` PK, `payment_id` FK → payments, `order_id` bigint unsigned (plain), `amount_minor` bigint unsigned, `reason` varchar(255) NULL, `status` enum('pending','completed','failed'), `provider_refund_id` varchar(255) NULL **UNIQUE**, `timestamps`. Index: `INDEX(payment_id)`.

### `payment_webhook_events`
`id` PK, `provider` varchar(50), `event_id` varchar(255), `event_type` varchar(100), `processed_at` datetime NULL, `created_at`. `UNIQUE(provider, event_id)` — makes webhook retries idempotent.

## 11. Promotions

### `coupons`
`id` PK, `code` varchar(50) **UNIQUE**, `type` enum('percentage','fixed'), `value` int unsigned (percent 0–100 or minor units — interpret by `type`), `min_order_minor` bigint unsigned default 0, `max_discount_minor` bigint unsigned NULL, `usage_limit` int unsigned NULL, `used_count` int unsigned default 0, `starts_at` datetime NULL, `ends_at` datetime NULL, `is_active` boolean default true, `timestamps`. Index: `(is_active, starts_at, ends_at)`.

### `coupon_redemptions`
`id` PK, `coupon_id` FK → coupons, `order_id` bigint unsigned, `user_id` bigint unsigned NULL, `amount_minor` bigint unsigned, `timestamps`. `UNIQUE(order_id, coupon_id)` — one use per order. Index: `INDEX(coupon_id)`.

## 12. Indexing and constraints summary

- Every FK column inside a module is indexed (including `users.role_id`).
- Every cross-module ID column is indexed because it is queried through filters.
- Uniqueness: email, slugs, SKU, `(product_id, size, color)`, role name, coupon code, order number, provider payment/refund/event IDs, `(cart_id, variant_id)`, `(reference_type, reference_id, variant_id)`, `(user_id, idempotency_key)`.
- Composite indexes follow the query shape: `(user_id, status)` for order history, `(status, created_at)` for admin lists, `(expires_at, status)` for reservation expiry.
- Use `UNSIGNED` for IDs and quantities; `CHECK` constraints for positive amounts and `reserved <= on_hand`.
- Do not add indexes speculatively — measure with slow query log once real data exists.

## 13. Migration organisation

- All migrations live in Laravel's single `database/migrations/` directory initially (simplest; no custom loader).
- Filename prefix order: Identity → Catalog → Customers → Inventory → Cart → Promotions → Ordering → Payments. Cross-module FKs do not exist, so ordering is mostly cosmetic — but keep it predictable.
- Each migration file names the owning module in a docblock comment.
- Future option: move to module-local migrations loaded via `$this->loadMigrationsFrom()` in each module provider **only when** the flat directory becomes unmanageable.

## 14. Explicitly deferred tables

`attribute_definitions`, `product_reviews`, `wishlists`, `shipments`, `shipping_rates`, `tax_rates`, `notifications`, `audit_logs`, `returns`, `rma_items`, `store_locations`, `warehouses`. (`brands` was implemented; see §6.)

Add them only when the corresponding unresolved requirement is answered. See [domain-analysis.md](../architecture/domain-analysis.md#7-missing-and-ambiguous-requirements).
