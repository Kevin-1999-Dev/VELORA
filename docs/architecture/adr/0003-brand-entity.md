# ADR 0003 — Brand as a Catalog Entity

- Status: **Accepted by explicit user decision (2026-12-05)**
- Context module: Catalog

## Context

The proposed database design stored a plain `brand` string on `products` and deferred a `brands` table. The implementation request asks for a brand table and a create API, with no seeder and custom data supplied by the user.

## Decision

- `brands` is a Catalog-owned aggregate with `id`, unique `name`, unique generated `slug`, optional `description`, `is_active`, and timestamps.
- Brand creation is an admin capability: `POST /api/v1/admin/brands`, protected by `auth:sanctum` + `can:admin`.
- The `CreateBrand` use case generates the slug from the name and rejects duplicates with a `409` / `brand_exists` error.
- Future `products` migrations use a Catalog-internal `brand_id` FK instead of a free-text `brand` column.
- No brand seeder is created; the user supplies brand data through the API.

## Consequences

- Brands are consistent, reusable catalog data rather than duplicated strings.
- Admin-only creation prevents customer tokens from writing catalog data.
- `403` responses on all `api/*` routes now use the documented `{ "error": { "code": "forbidden", ... } }` envelope.
- The legacy free-text brand value is gone from the proposed product schema; no data migration is needed because `products` does not exist yet.

## Alternatives considered

1. **Keep a free-text brand on products** — less code, but two sources of truth and no consistent brand metadata. Rejected by the user's decision.
2. **Public brand creation** — simpler, but violates the documented admin-only catalog boundary. Rejected.
3. **Seeding default brands** — rejected by the user; brands are entered manually.

## Implementation reference

- `database/migrations/2026_12_05_060000_create_brands_table.php`
- `modules/Catalog/Domain`, `Application/Commands/CreateBrand`, `Infrastructure/Repositories/EloquentBrandRepository`
- `modules/Catalog/Presentation/Http/Controllers/BrandController.php`
- `modules/Catalog/Presentation/Http/routes.php`
