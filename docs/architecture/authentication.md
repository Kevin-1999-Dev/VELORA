# Authentication & Authorization

> Status: **Design proposal — awaiting review**. Sanctum is installed; the admin/user bearer login endpoint is implemented. Registration, protected endpoints, and logout remain unimplemented.

## 1. Requirements to satisfy

- Customers register, log in and access their own data.
- Admins log in and manage catalog, orders, stock, payments and promotions.
- API endpoints are protected; authorization is checked server-side on every request.
- Admin and customer privileges must be cleanly separable for security review.

## 2. Recommendation

Use **Laravel Sanctum** with **one shared `users` table**, **roles via a single `role_id` foreign key**, **Policies** for ownership checks, and **route-group middleware** for role checks. This is the smallest design that satisfies the requirements and keeps Identity as the single source of truth.

```mermaid
flowchart LR
    FE[React app] -->|Bearer token or SPA cookie| G["auth:sanctum guard"]
    G --> U[users + roles]
    G --> R{role check}
    R -->|customer| C["Customer API<br/>/api/v1/..."]
    R -->|admin| A["Admin API<br/>/api/v1/admin/..."]
    C --> P["Policies<br/>ownership checks"]
    A --> Q["Policies + admin role"]
```

## 3. One shared users table vs separate admin table

| Option | Pros | Cons | Decision |
|---|---|---|---|
| **One `users` table + roles** | One login flow, one token model, an admin can also shop, easy audit of one identity, less duplication. | A bug in role assignment can escalate privileges; admin-specific fields live beside customer fields. | **Chosen.** |
| Separate `admins` table/guard | Strong physical separation; simpler mental model for staff-only data. | Duplicate auth flows, two token stores, harder to support "admin who is also a customer", more code. | Rejected for now. |
| Separate databases | Strongest isolation. | Operationally heavy for a single deployment. | Rejected. |

Mitigations for the chosen option:
- Role/permission assignment is an Identity-only operation, never a request field. `role_id`/roles are excluded from mass assignment and from public registration.
- Admin endpoints live under a distinct `/api/v1/admin/*` prefix with an explicit role middleware.
- Policies always check ownership in addition to role (an admin policy is not a substitute for a customer's own-order check where applicable).
- Tokens carry abilities; abilities are *not* the source of truth for authorization — the database role is.

## 4. Roles and permissions

**Phase 1 (implemented):** two roles in `roles` — `admin` and `user` — and a single `users.role_id` foreign key. Each account has exactly one role; there is no `role_user` pivot. This overrides the earlier pivot proposal; see [ADR 0001](adr/0001-user-role-model.md).

**Phase 2 (deferred):** `permissions` + `permission_role` when staff need granular rights (e.g. `manage_orders`, `manage_catalog`). Introduce a pivot later only if multiple roles per account become a real requirement.

Sanctum token abilities may be used for coarse API scopes (e.g. `orders:read`), but must be revocable and derived from the user's roles at issuance.

## 5. Authentication flows

### Customer registration
`POST /api/v1/register` → validate → Identity creates user, assigns `user` role → `UserRegistered` event creates customer profile → return user DTO + token (or require login; decide). Public route, rate-limited.

### Login (implemented)
`POST /api/v1/login` (route name `v1.login`, public, throttled to 6 attempts/minute) → `LoginRequest` validates email/password → Identity's `AuthenticateUser` use case verifies credentials → `AccessTokenIssuer` issues a Sanctum bearer token → JSON response with `data.user`, `data.access_token`, `data.token_type`, `data.expires_in`, and `meta.request_id`. Invalid credentials return `401` with code `invalid_credentials`; there is no distinction between wrong email and wrong password. Validation failures return `422`.

### Token mode: bearer vs SPA cookie

| Mode | Pros | Cons | Decision |
|---|---|---|---|
| Bearer token via `HasApiTokens` | Simple with a decoupled React app on another origin; easy mobile reuse; explicit revocation. | Token stored in JS (XSS risk); no automatic renewal unless designed. | **Chosen** — 30-day expiry, no refresh endpoint. |
| Sanctum SPA cookie | HttpOnly cookie, CSRF protection, familiar session semantics. | Requires same-site domain/config, CSRF handling, cookie-aware frontend. | Optional if frontend is served from the same domain. |

Bearer tokens with a 30-day lifetime are now implemented; see [ADR 0002](adr/0002-api-token-strategy.md). Cookie mode remains an option if the deployment becomes same-domain and HttpOnly storage is preferred.

### Logout / revocation (implemented)
`POST /api/v1/logout` (route name `v1.logout`, `auth:sanctum`) deletes **only the current bearer token**. The controller passes the token id and authenticated user id to `LogoutUser`; the `AccessTokenRevoker` adapter checks both values before deleting. The response is `200` with a confirmation message and `meta.request_id`; unauthenticated calls return `401` with code `unauthenticated`. Revoking all other tokens and admin token revocation remain unimplemented.

### Password reset and email verification
Deferred. Do not build them until requirement #11 is answered; design leaves routes in Identity's module.

## 6. Authorization mechanics

| Concern | Mechanism | Rule |
|---|---|---|
| Is the caller authenticated? | `auth:sanctum` middleware on `/api/v1` groups (public routes opt out) | Never rely on the frontend hiding buttons. |
| Is the caller an admin? | Identity defines an `admin` Gate; admin routes use `auth:sanctum` + `can:admin` (already applied to `/api/v1/admin/brands`) | Role check happens after authentication; failures return `403` with code `forbidden`. |
| May this user see/change *this* order/address/cart? | Policy per module (`OrderPolicy`, `AddressPolicy`, `CartPolicy`) | Ownership checked with `user_id` from the token, never from the request body. |
| May this user perform a high-risk action? | Gate/ability derived from permissions (phase 2) | Deny by default. |
| External PSP webhooks | Signed request verification in Payments, no user auth | Idempotent by provider event id. |

Policies live in each owning module's `Presentation` (or `Application` authorization port if reused); they call the module's public queries — they never query Eloquent from another module.

## 7. Security boundaries

1. **No trust in client input for identity or role.** `user_id` always comes from `$request->user()`.
2. **Mass-assignment protection.** `role`, `role_id`, `is_admin`, `status` are never fillable from public requests.
3. **Admin surface separation.** `/api/v1/admin/*` uses a distinct middleware stack; admin endpoints never accept a `user_id` to impersonate without an explicit, audited feature.
4. **Rate limiting.** Login and register endpoints throttled; checkout throttled per user.
5. **Token hygiene.** Tokens shown once, stored hashed by Sanctum, revocable, no tokens in logs or URLs.
6. **PII.** Never log passwords, tokens, full card data, or full addresses (`architecture-rules.md` rule 32).
7. **CORS/CSRF.** Bearer mode: restrict allowed origins. Cookie mode: enforce Sanctum's CSRF cookie flow.
8. **Audit trail.** Admin role changes and refunds should be logged (deferred `audit_logs` table; log identifiers and actor, not payloads).

## 8. Trade-offs

| Decision | Gain | Cost |
|---|---|---|
| Shared users table | Simpler, one identity | Requires disciplined role checks; no hard DB separation between staff and customers. |
| Single `role_id` column | Simple, explicit, one role per account | Cannot hold multiple roles without migrating to a pivot; role values guarded by the `RoleName` value object. |
| Policies + middleware | Fine-grained, testable authorization | More classes than a simple `is_admin` flag. |
| Bearer tokens | Works with decoupled frontend | XSS risk; plan token storage and lifetime carefully. |
| Sanctum (vs Passport) | Lightweight, no OAuth complexity | No OAuth2 flows if a future partner integration needs them. |

## 9. Open questions for you

1. ~~Should the customer role be named `customer` or `user`?~~ **Decided:** `admin` and `user`.
2. ~~Token lifetime and refresh strategy?~~ **Decided:** 30-day bearer token, no refresh endpoint.
3. Is email verification required before checkout?
4. Do admins need granular permissions at launch, or are two roles enough?
5. ~~Bearer tokens or SPA cookies?~~ **Decided:** bearer tokens.
6. MFA for admins — now or later?
7. Can an admin place orders as a customer (same user with both roles), or must staff accounts be separate?
