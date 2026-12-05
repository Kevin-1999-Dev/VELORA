# ADR 0001 — User Role Model

- Status: **Accepted by explicit user decision (2026-12-05)**
- Context module: Identity

## Context

The proposed architecture described a `roles` table plus a `role_user` pivot so a user could hold several roles, with role names `admin` and `customer`. The implementation request specified the opposite: a **role column on `users`** and exactly two roles named **`admin`** and **`user`**.

## Decision

- `roles` contains exactly two rows: `admin` and `user`.
- `users` has a required `role_id` foreign key to `roles` (Identity-internal FK; no cross-module FK rule is broken).
- Each account has exactly one role. There is no `role_user` pivot in phase 1.
- `permissions` / `permission_role` remain deferred; they are not needed for two roles.
- Allowed role names are enforced by `Modules\Identity\Domain\ValueObjects\RoleName`.

## Consequences

- Authorization is simpler: read `$user->role->name` directly; no role join for the common case.
- A person needing both admin and customer privileges must use two accounts.
- Supporting multiple roles later requires a migration to a pivot and changes to `CreateUser`, `User`, and authorization checks.
- The earlier `role_user` sections of the proposed docs have been updated to match this decision.

## Alternatives considered

1. **Keep the documented `role_user` pivot** — supports multiple roles and future permissions, but adds a join and does not match the explicit request. Rejected for now.
2. **Separate `admins` table/guard** — stronger isolation, but duplicates authentication and prevents an admin from also being a customer. Rejected in `authentication.md`.

## Implementation reference

- Migration: `database/migrations/2026_12_05_000001_create_roles_table.php`
- Migration: `database/migrations/2026_12_05_000002_add_role_id_to_users_table.php`
- Use cases: `CreateRole`, `CreateUser`
- Seeders: `RoleSeeder`, `UserSeeder`
