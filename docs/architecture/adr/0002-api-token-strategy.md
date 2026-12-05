# ADR 0002 — API Token Strategy

- Status: **Accepted by explicit user decision (2026-12-05)**
- Context module: Identity

## Context

The authentication design left token mode and lifetime open. The React frontend is a separate application with no API client yet, and the API needs a revocable, stateless credential for both admin and user accounts.

## Decision

- Use Laravel Sanctum bearer tokens (`HasApiTokens`) issued by `POST /api/v1/login`.
- Token lifetime is **30 days** (`SANCTUM_TOKEN_EXPIRATION=43200` minutes); there is no refresh endpoint in this phase.
- Sanctum SPA cookie mode is not used; it remains an option if the deployment becomes same-domain.
- Login is public and throttled to 6 attempts/minute; invalid credentials return a single stable `invalid_credentials` error.
- Authorization remains database-role based; token abilities are not the source of truth.

## Consequences

- Works with a decoupled frontend and mobile clients without CSRF cookie setup.
- Tokens are stored in JavaScript by the client, so XSS protection is the frontend's responsibility.
- A 30-day token remains valid after a password change until revoked; add revocation/password-change handling before production if required.
- No refresh endpoint means users must log in again after expiry.

## Alternatives considered

1. **Sanctum SPA cookie (HttpOnly)** — better XSS posture and CSRF protection, but requires same-domain deployment and cookie-aware frontend. Deferred.
2. **Never-expiring tokens** — simpler, rejected due to weaker security.
3. **Laravel Passport / OAuth2** — unnecessary complexity for a first-party app.

## Implementation reference

- `config/sanctum.php`, `.env.example` (`SANCTUM_TOKEN_EXPIRATION`)
- `modules/Identity/Infrastructure/Adapters/SanctumAccessTokenIssuer.php`
- `modules/Identity/Infrastructure/Adapters/SanctumAccessTokenRevoker.php`
- `modules/Identity/Presentation/Http/Controllers/AuthController.php`
- `modules/Identity/Presentation/Http/Controllers/LogoutController.php`
- `routes/api.php`, `modules/Identity/Presentation/Http/routes.php`
