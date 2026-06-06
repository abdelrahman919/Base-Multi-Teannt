# Multi-Tenant SaaS Base — Architecture & Documentation

**Stack:** Laravel 12 | Sanctum 4 | Spatie Permission 7 | Stancl Tenancy 3
**Architecture:** Central DB + per-tenant isolated databases
**API-only** — stateless, token-based, no sessions

---

## Table of Contents

1. [Packages](#1-packages)
2. [Database Architecture](#2-database-architecture)
3. [Tenancy Setup](#3-tenancy-setup)
4. [Authentication](#4-authentication)
5. [Authorization & Permissions](#5-authorization--permissions)
6. [Impersonation](#6-impersonation)
7. [Tenant Provisioning](#7-tenant-provisioning)
8. [API Routes](#8-api-routes)
9. [Events & Audit Logging](#9-events--audit-logging)
10. [Middleware](#10-middleware)
11. [API Response Envelope](#11-api-response-envelope)
12. [Database Schema](#12-database-schema)
13. [Extending the Base](#13-extending-the-base)

---

## 1. Packages

| Package | Version | Purpose |
|---------|---------|---------|
| `laravel/framework` | ^12.0 | Application framework |
| `stancl/tenancy` | ^3.8 | Multi-tenancy with database-per-tenant isolation |
| `laravel/sanctum` | ^4.0 | API token authentication (multi-guard) |
| `spatie/laravel-permission` | ^7.2 | Role-based access control (RBAC) |

No domain-specific packages. Everything above is infrastructure.

---

## 2. Database Architecture

Two database connections are configured in `config/database.php`:

**Central connection** (`central`) — platform-level data:
- Tenants, domains, central admins, impersonation audit logs
- Default database name: `saas_central` (env: `CENTRAL_DB_DATABASE`)

**Tenant template connection** (`tenant_template`) — per-tenant data:
- Staff users, customers, permissions, roles, auth audit logs, Sanctum tokens
- Database name is `null` in config — overwritten at runtime by `DatabaseTenancyBootstrapper`
- Each tenant gets its own database named `tenant_{id}` (configurable prefix via `TENANT_DB_PREFIX`)

> The template connection must NOT be named `tenant` — Stancl reserves that name for the active runtime connection and purges it between tenant switches.

### Environment Variables

```env
# Central database
CENTRAL_DB_HOST=127.0.0.1
CENTRAL_DB_PORT=3306
CENTRAL_DB_DATABASE=saas_central
CENTRAL_DB_USERNAME=root
CENTRAL_DB_PASSWORD=

# Tenant database credentials (database name set at runtime)
TENANT_DB_HOST=127.0.0.1
TENANT_DB_PORT=3306
TENANT_DB_USERNAME=root
TENANT_DB_PASSWORD=
TENANT_DB_PREFIX=tenant_
```

---

## 3. Tenancy Setup

Configured in `config/tenancy.php`. Tenant resolution happens via domain matching.

### Bootstrappers (run in order on every tenant request)

| # | Bootstrapper | What it does |
|---|-------------|--------------|
| 1 | `DatabaseTenancyBootstrapper` | Switches the DB connection to the tenant's database |
| 2 | `CacheTenancyBootstrapper` | Prefixes cache keys with tenant ID |
| 3 | `QueueTenancyBootstrapper` | Propagates tenant context into queued jobs |
| 4 | `PermissionCacheBootstrapper` (custom) | Sets Spatie's cache key to `spatie.permission.cache.tenant.{id}` — prevents permission bleed between tenants in queue workers |

### Central Domains

Configured via `tenancy.central_domains`. Requests to these domains skip tenancy and hit the central DB directly.

Default: `localhost`, `127.0.0.1` (configurable via env).

### Tenant Model

`App\Models\Central\Tenant` extends Stancl's `BaseTenant` and implements `TenantWithDatabase` + `HasDomains`. Tenant attributes (name, slug, status) are stored in a JSON `data` column and accessed as magic properties.

---

## 4. Authentication

Three Sanctum guards, each with its own user model and token table.

### Guards Overview

| Guard | Model | DB | Token Table | Token Name |
|-------|-------|----|-------------|------------|
| `central` | `CentralAdmin` | Central | `personal_access_tokens` | `central-session` |
| `staff` | `Tenant\User` | Tenant | `personal_access_tokens` | `staff-session` |
| `customer` | `Tenant\Customer` | Tenant | `personal_access_tokens` | `customer-session` |

### Token Resolution

Sanctum uses its default `PersonalAccessToken` model. Each context naturally queries the correct `personal_access_tokens` table because stancl/tenancy switches the DB connection before auth middleware runs — central routes use the central DB, tenant routes use the tenant DB.

### Auth Services

Each guard has a dedicated auth service:

**`CentralAuthService`** — validates credentials against `central_admins`, creates `central-session` token.

**`StaffAuthService`** — validates credentials against tenant `users` table, checks `is_active`, creates `staff-session` token, fires `UserLoggedIn` event.

**`CustomerAuthService`** — uses a **pluggable handler pattern**:

```
CustomerAuthService
  ├── EmailPasswordAuthHandler  (active)
  ├── OtpAuthHandler            (future — add handler, no service/controller changes)
  └── SocialAuthHandler         (future — add handler, no service/controller changes)
```

Handlers implement `CustomerAuthHandlerInterface` and are registered in `AppServiceProvider`:

```php
$this->app->bind(CustomerAuthService::class, fn() => new CustomerAuthService([
    new EmailPasswordAuthHandler(),
]));
```

The service iterates handlers calling `supports()` to find the right one for the auth method. To add a new method:
1. Create a handler implementing `CustomerAuthHandlerInterface`
2. Add a case to the `CustomerAuthMethod` enum
3. Register the handler in `AppServiceProvider`

### Models

**CentralAdmin** — `name`, `email`, `password`, `is_super_admin`, `email_verified_at`, `last_login_at`. Uses `HasApiTokens`.

**Tenant\User** (Staff) — `name`, `email`, `password`, `is_active`, `email_verified_at`, `last_login_at`. Uses `HasApiTokens` + Spatie `HasRoles` (guard: `staff`).

**Tenant\Customer** — `name`, `phone`, `email`, `password`, `is_active`, `phone_verified_at`, `last_login_at`. Uses `HasApiTokens` only — no Spatie roles. Phone and email are each nullable (at least one required, enforced at app layer).

---

## 5. Authorization & Permissions

### Roles

Defined in `App\Enums\Role`:

| Role | Type | Description |
|------|------|-------------|
| `SUPER_ADMIN` | Conceptual | Maps to `CentralAdmin.is_super_admin` DB column. Not a Spatie role. |
| `CUSTOMER` | Conceptual | Soft marker for customer-type users. No Spatie involvement. |
| `SUPER_TENANT` | Spatie (tenant DB) | Full Gate bypass within own tenant (break-glass). |
| `TENANT_ADMIN` | Spatie (tenant DB) | Full access within tenant. |

Roles marked `isTenantSpatie() === true` are seeded into every tenant database on provisioning.

### Permissions

Two generic permission enums ship with the base:

**StaffPermission:** `staff.view`, `staff.invite`, `staff.update_role`, `staff.remove`
**RolePermission:** `role.view`, `role.create`, `role.update`, `role.delete`, `role.assign`

### PermissionRegistry

`App\Support\PermissionRegistry` is the single source of truth:

- `allSlugs()` — returns every permission slug to seed
- `tenantRoles()` — returns role slugs to create in tenant DBs
- `rolePermissionMap()` — maps each role to its permission set

### Gate Bypass Logic

Two bypass rules configured in `AppServiceProvider::boot()`:

1. **Central Super Admin** — if user is `CentralAdmin` with `is_super_admin === true`, all Gate checks return `true`. Structurally isolated: central tokens never resolve in tenant DBs.

2. **Tenant Super Tenant** — if tenancy is initialized, user is `Tenant\User` with `super_tenant` role, AND the current token is NOT an impersonation token (token name !== `staff-impersonation`). This prevents privilege escalation during impersonation.

---

## 6. Impersonation

`App\Services\Impersonation\ImpersonationService` handles two paths:

### Central Admin -> Tenant Staff

1. Initialize tenancy for target tenant
2. Load target user, enforce safety checks
3. Create `staff-impersonation` token (2-hour TTL) on tenant's `personal_access_tokens`
4. Write audit record to central `impersonation_sessions` table
5. End tenancy, fire `ImpersonationStarted` event
6. Return `{token, session_id, expires_in}`

### Tenant Admin -> Tenant Staff

1. Tenancy already initialized (domain middleware)
2. Block if initiator holds an impersonation token (no chained impersonation)
3. Load target user, enforce safety checks
4. Create `staff-impersonation` token (2-hour TTL)
5. Write audit record, fire event
6. Return `{token, session_id, expires_in}`

### Safety Invariants

- No self-impersonation
- No impersonating users with `super_tenant` role (no upward escalation)
- No double-impersonation (target can't already be impersonated)
- Impersonation tokens don't trigger `super_tenant` Gate bypass

### Stopping Impersonation

`POST /staff/impersonation/stop`:
1. Verify current token is `staff-impersonation`
2. Delete token first (security-critical)
3. Update audit record with `end_reason`
4. Fire `ImpersonationStopped` event

### Frontend Support

`StaffUserResource` includes an `impersonating` field:
- `false` for normal sessions
- `{id, name, type}` when active impersonation detected (looked up via token ID)

---

## 7. Tenant Provisioning

`App\Services\Central\TenantProvisioningService::provision()`:

1. **Guard** — check no tenant with same slug exists
2. **Create tenant** row in central DB (fires `TenantCreated` event which triggers):
   - `CreateDatabase` — creates the tenant database
   - `MigrateDatabase` — runs `database/migrations/tenant/` migrations
   - `SeedDatabase` — runs `TenantDatabaseSeeder` (permissions + roles)
3. **Create domain** mapping (subdomain routing)
4. **Create admin user** (optional) — if admin credentials provided:
   - Initialize tenancy, create user with `super_tenant` role, end tenancy
5. **Return** tenant with domains

**Error handling:** If anything fails after step 2, the tenant is deleted (fires `TenantDeleted` -> `DeleteDatabase`). Original exception is re-thrown.

### Seeder Chain

```
TenantDatabaseSeeder
  ├── TenantPermissionSeeder  — seeds all permissions and roles from PermissionRegistry
  └── TenantSuperUserSeeder   — creates initial super_tenant user (skips if no credentials)
```

---

## 8. API Routes

### Central Routes (`routes/api.php`)

All prefixed with `/central`, scoped to central domains only.

| Method | Endpoint | Guard | Controller | Description |
|--------|----------|-------|------------|-------------|
| POST | `/central/auth/login` | — | `CentralAdminController::login` | Admin login |
| POST | `/central/auth/logout` | `auth:central` | `CentralAdminController::logout` | Admin logout |
| GET | `/central/auth/me` | `auth:central` | `CentralAdminController::me` | Admin profile |
| POST | `/central/tenants` | `auth:central` | `TenantController::store` | Provision tenant |
| DELETE | `/central/tenants/{tenant}` | `auth:central` | `TenantController::delete` | Delete tenant |
| POST | `/central/tenants/{tenantId}/users/{userId}/impersonate` | `auth:central` | `ImpersonationController::impersonate` | Impersonate staff |

### Tenant Routes (`routes/tenant.php`)

Accessible on tenant domains only. `InitializeTenancyByDomain` runs before all routes.

| Method | Endpoint | Guard | Controller | Description |
|--------|----------|-------|------------|-------------|
| POST | `/auth/login` | — | `AuthController::login` | Staff login |
| POST | `/auth/logout` | `auth:staff` | `AuthController::logout` | Staff logout |
| GET | `/auth/me` | `auth:staff` | `AuthController::me` | Staff profile |
| POST | `/customer/auth/login` | — | `CustomerAuthController::login` | Customer login |
| POST | `/customer/auth/register` | — | `CustomerAuthController::register` | Customer register |
| POST | `/customer/auth/logout` | `auth:customer` | `CustomerAuthController::logout` | Customer logout |
| GET | `/customer/auth/me` | `auth:customer` | `CustomerAuthController::me` | Customer profile |
| POST | `/staff/impersonation/stop` | `auth:staff` | `TenantImpersonationController::stop` | Stop impersonation |
| POST | `/staff/users/{userId}/impersonate` | `auth:staff` + `role:tenant_admin` | `TenantImpersonationController::impersonate` | Impersonate staff |

---

## 9. Events & Audit Logging

### Auth Events (fired in tenant context)

| Event | Trigger | Data |
|-------|---------|------|
| `UserLoggedIn` | Staff login success | user, ip, userAgent |
| `UserLoggedOut` | Staff logout | user, ip, userAgent |
| `UserLoginFailed` | Staff login failure | email, ip, userAgent |
| `CustomerLoggedIn` | Customer login success | customer, ip, userAgent |
| `CustomerLoggedOut` | Customer logout | customer, ip, userAgent |
| `CustomerLoginFailed` | Customer login failure | email, ip, userAgent |
| `CustomerRegistered` | Customer registration | customer, ip, userAgent |

**Listener:** `WriteAuthAuditLog` — writes to `auth_audit_logs` table (tenant DB, append-only).

### Impersonation Events

| Event | Trigger | Data |
|-------|---------|------|
| `ImpersonationStarted` | Impersonation begins | impersonatorId, impersonatorType, target, tenantId |
| `ImpersonationStopped` | Impersonation ends | tokenId, tenantId |

**Listener:** `WriteTenantImpersonationLog` — writes to `auth_audit_logs` (handles tenancy lifecycle for cross-DB path).

---

## 10. Middleware

Registered in `bootstrap/app.php`:

| Middleware | Scope | Purpose |
|-----------|-------|---------|
| `SetLocale` | Prepended to API stack | Sets app locale from `?lang` query param or `Accept-Language` header. Supports: `ar`, `en`. |
| `LogRequests` | Prepended to API stack | Logs method, URL, IP, user agent, auth user ID, status, duration. Sanitizes sensitive fields. |
| `InitializeTenancyByDomain` | Tenant routes | Resolves tenant from domain, initializes tenancy context. |
| `role` | Alias (Spatie) | `role:tenant_admin` — checks Spatie role. |
| `permission` | Alias (Spatie) | `permission:staff.view` — checks Spatie permission. |

---

## 11. API Response Envelope

`App\Support\ApiResponse` provides a consistent JSON structure for all responses.

**Success:**
```json
{
  "success": true,
  "message": "Operation successful",
  "data": { ... }
}
```

**Error:**
```json
{
  "success": false,
  "message": "Error description",
  "errors": { "field": ["validation error"] }
}
```

All framework exceptions (Validation, Authentication, Authorization, ModelNotFound) are rendered through this envelope via `bootstrap/app.php`.

---

## 12. Database Schema

### Central Database

| Table | Purpose |
|-------|---------|
| `tenants` | Tenant records (Stancl). ID, JSON data column, timestamps. |
| `domains` | Domain-to-tenant mappings (Stancl). |
| `central_admins` | Platform admins. Fields: name, email, password, is_super_admin, email_verified_at, last_login_at. |
| `personal_access_tokens` | Sanctum tokens for central admins. |
| `impersonation_sessions` | Audit trail for all impersonation sessions. Tracks impersonator, target, token, timing, end reason. |
| `cache` | Laravel cache table. |
| `jobs` / `job_batches` / `failed_jobs` | Laravel queue tables. |

### Tenant Database (per tenant)

| Table | Purpose |
|-------|---------|
| `users` | Staff users. Fields: name, email, password, is_active, email_verified_at, last_login_at. |
| `customers` | End-user customers. Fields: name, phone, email, password (all nullable except id), is_active, phone_verified_at. |
| `personal_access_tokens` | Sanctum tokens for both staff and customers (polymorphic). |
| `permissions` | Spatie permission records (guard: staff). |
| `roles` | Spatie role records (guard: staff). |
| `model_has_permissions` | Spatie join table. |
| `model_has_roles` | Spatie join table. |
| `role_has_permissions` | Spatie join table. |
| `auth_audit_logs` | Append-only audit log. Fields: event, actor_type, actor_id, actor_email, ip_address, user_agent, metadata (JSON). |
| `cache` | Laravel cache table (tenant-scoped). |

---

## 13. Extending the Base

### Adding Domain Permissions

1. Create an enum in `app/Enums/Permissions/`:

```php
<?php
namespace App\Enums\Permissions;

enum ProductPermission: string
{
    case VIEW   = 'product.view';
    case CREATE = 'product.create';
    case UPDATE = 'product.update';
    case DELETE = 'product.delete';
}
```

2. Register in `PermissionRegistry::allSlugs()`:

```php
public static function allSlugs(): array
{
    return array_merge(
        array_column(StaffPermission::cases(), 'value'),
        array_column(RolePermission::cases(), 'value'),
        array_column(ProductPermission::cases(), 'value'),  // <-- add
    );
}
```

3. Add roles and map permissions in `rolePermissionMap()`.

### Adding New Roles

1. Add a case to `App\Enums\Role`
2. Include it in `isTenantSpatie()` if it should be seeded
3. Map its permissions in `PermissionRegistry::rolePermissionMap()`

### Adding Customer Auth Methods

1. Create a handler in `app/Services/Tenant/Customer/Handlers/` implementing `CustomerAuthHandlerInterface`
2. Add a case to `CustomerAuthMethod` enum
3. Register the handler in `AppServiceProvider`:

```php
$this->app->bind(CustomerAuthService::class, fn() => new CustomerAuthService([
    new EmailPasswordAuthHandler(),
    new OtpAuthHandler(),  // <-- add
]));
```

No controller or service changes needed.

### Adding Tenant Migrations

Place migration files in `database/migrations/tenant/`. They run automatically on tenant provisioning and can be applied to existing tenants via:

```bash
php artisan tenants:migrate
```

### Adding Tenant Routes

Add routes to `routes/tenant.php`. Tenancy is already initialized. Use guards and role middleware:

```php
Route::middleware(['auth:staff', 'permission:product.view'])->group(function () {
    Route::get('/products', [ProductController::class, 'index']);
});
```

### Adding Central Routes

Add routes inside the `Route::middleware('auth:central')` group in `routes/api.php`.
