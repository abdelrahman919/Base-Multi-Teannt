# Backend Implementation Plan — Qasr El Nile (Multi-Tenant)

**Stack:** Laravel 12 · stancl/tenancy v3 · spatie/laravel-permission v7 · Sanctum v4 · Redis · Paymob · Vonage SMS
**Architecture:** Hybrid — central DB for global data, per-tenant DB for all booking/operational data
**Status:** Block 1 complete · Block 3 partial (models + migrations done, provisioning service pending) · Block 4 partial (config + models done, controllers pending)

> **Scheduled Jobs & Cron Tracking:** Every scheduled Artisan command and queued job added to this project must also be registered in [`SCHEDULED_JOBS.md`](./SCHEDULED_JOBS.md) at the repo root. Keep that file up to date — it is the single source of truth for ops/deployment reference.

> Tasks are ordered strictly by dependency. A block cannot begin until all blocks above it are complete.
> Each block is self-contained and shippable. Do not start block N+1 while block N has unresolved issues.

---

## BLOCK 1 — Project Bootstrap & Multi-Tenancy Foundation
> Everything else depends on this. No feature work begins until this block is green.

- [x] Create new Laravel 12 project
- [x] Install and configure `stancl/tenancy` package (v3.10)
- [x] Install `spatie/laravel-permission` (v7.2)
- [x] Define the central/tenant database boundary in `tenancy.php` config:
  - Central models: `Tenant`, `Domain`, `CentralAdmin`
  - Tenant models: everything else (users, customers, bookings, payments, etc.)
- [x] Configure tenant identification strategy: `InitializeTenancyByDomain`
- [x] Create central database migrations:
  - `tenants` + `domains` — published by stancl
  - `central_admins` — id, name, email, password, is_super_admin, timestamps
  - `central_admin_personal_access_tokens` — isolated Sanctum token table on central DB
- [x] Create tenant database migration template (`database/migrations/tenant/`):
  - `users` (staff), `customers`, `personal_access_tokens`
  - `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` (spatie, tenant-scoped)
  - venues, bookings, payments etc. — pending (Block 5+)
- [x] Configure `MySQLDatabaseManager` for tenant DB creation
- [x] Configure `InitializeTenancyByDomain` middleware — registered in `bootstrap/app.php` via `then:` callback
- [x] Set up `.env` + `.env.example` with two DB connections: `central` and `tenant` (dynamic)
- [x] Configure `PermissionCacheBootstrapper` — clears spatie in-memory cache on every tenant switch
- [x] Configure three Sanctum auth guards: `staff`, `customer`, `central`
- [x] Configure `config/permission.php` — `connection => null` for tenant DB deferral
- [x] Configure `TenancyServiceProvider` — auto-discovered via package discovery, confirmed in `bootstrap/cache/packages.php`
- [x] Wire `TenantCreated` event in `AppServiceProvider` → `CreateDatabase` + `MigrateDatabase` jobs run synchronously via `Bus::dispatchSync()` on every new tenant save
- [x] Delete default `app/Models/User.php` — replaced by `Tenant\User` and `Central\CentralAdmin`
- [ ] Verify tenancy bootstrap: create one test tenant, seed its DB, confirm isolation

---

## BLOCK 2 — Central: Subscription Tiers & Permission System
> Must exist before any tenant can be created with meaningful configuration.

- [ ] Create `SubscriptionTier` central model with `TierPermission` relationship
- [ ] Define the permission key registry — a documented enum of all valid permission keys:
  - `max_branches` (int)
  - `max_staff_accounts` (int)
  - `can_use_custom_domain` (bool)
  - `can_inject_css` (bool)
  - `can_reorder_sections` (bool)
  - `can_customize_sms_template` (bool)
  - `can_remove_platform_badge` (bool)
  - `can_use_service_providers` (bool)
  - `can_export_reports` (bool)
  - `template_access` (array — list of template slugs)
  - `max_gallery_images` (int)
  - `analytics_retention_days` (int)
- [ ] Create `TenantPermissionService` — central service that resolves a tenant's current permissions by reading their active subscription tier
- [ ] Create `HasTierPermission` Gate — registered in `AuthServiceProvider`, usable in any context: `Gate::check('tier', 'can_use_custom_domain')`
- [ ] Seed 4 default tiers (Starter, Professional, Premium, Enterprise) with permission sets
- [ ] Create `TenantSubscriptionObserver` — when subscription tier changes, clear cached permission set for that tenant
- [ ] Cache resolved permission sets in Redis with tenant-scoped key, TTL 1 hour

---

## BLOCK 3 — Central: Tenant Provisioning & Admin Auth
> Required before any tenant can log in or operate.

- [x] Create `CentralAdmin` model with Sanctum `HasApiTokens` trait — `newTokenModel()` override routes tokens to `central_admin_personal_access_tokens` on central DB
- [x] Create `CentralPersonalAccessToken` model — extends Sanctum base, locked to central DB and custom table
- [ ] Create `CentralAdminController` with `login`, `me`, `logout` — POST `/central/auth/login`
- [ ] Create `TenantController` (central admin only):
  - `index` — list all tenants with subscription status, usage summary
  - `store` — create tenant: provisions DB, runs tenant migrations, creates default roles, seeds default theme
  - `show` — full tenant detail
  - `update` — update tenant name, status
  - `suspend` / `restore` — toggle tenant active status
  - `destroy` — soft delete only, never hard delete
- [ ] Create `TenantSubscriptionController` — assign/change/cancel tier for a tenant
- [ ] Create `DomainController` (central admin only) — add custom domain, trigger verification
- [ ] Tenant creation flow (triggered by `TenantController@store`):
  1. Create `Tenant` row in central DB
  2. Create `Domain` row (subdomain) in central DB
  3. Fire `TenantCreated` event → listener provisions tenant DB
  4. Run tenant migrations on new DB
  5. Seed default roles in tenant DB (tenant_admin, checkin_staff, branch_manager, service_provider)
  6. Seed default permissions in tenant DB
  7. Seed default theme_settings row with Starter template
  8. Create initial `tenant_admin` user record in tenant DB
  9. Assign `tenant_subscriptions` row with chosen tier
  10. Return tenant credentials to central admin
- [ ] Write `TenantProvisioningService` encapsulating steps 1–10
- [ ] Write provisioning failure rollback — if any step fails, clean up partial state

---

## BLOCK 4 — Tenant: Auth, Roles & Permission Enforcement
> Foundation for all tenant-side features. All subsequent tenant APIs are gated by this.

- [x] Install and configure `spatie/laravel-permission` in tenant context (tenant DB scoped via `connection => null`)
- [x] Create `Tenant\User` model — `HasApiTokens` + `HasRoles`, `$guard_name = 'staff'`, tenant DB connection
- [x] Create `Tenant\Customer` model — `HasApiTokens` only, supports both OTP and email+password auth, nullable phone+password
- [x] Create `Central\Tenant` model — extends stancl base, implements `TenantWithDatabase`
- [x] Register spatie middleware aliases (`role`, `permission`, `role_or_permission`) in `bootstrap/app.php`
- [x] Scaffold tenant route groups in `routes/tenant.php` — `auth:staff` and `auth:customer` guards
- [x] Scaffold central route group in `routes/api.php` — `auth:central` guard
- [ ] Create default role seeder (runs on tenant provisioning):
  - `tenant_admin` — full access within tenant
  - `branch_manager` — manage assigned branches only
  - `checkin_staff` — check-in only, read-only booking view
  - `service_provider` — manage own services, view own bookings
  - `reporting_only` — read-only reports and dashboard
- [ ] Create `AuthController` (tenant staff) — `login` (email+password), `me`, `logout`
- [ ] Create `CustomerAuthController` (tenant customer) — `login` (email+password), `register`, `me`, `logout`
- [ ] Apply `auth:staff` / `auth:customer` middleware to appropriate tenant route groups
- [ ] Create `CheckRole` middleware — validates `user.role` against allowed roles per route group
- [ ] Create `CheckTierPermission` middleware — validates tenant's active tier has required permission key before allowing route
- [ ] Create Policy base class `TenantPolicy` — all tenant policies extend this, ensures user belongs to same tenant
- [ ] Create individual Policies:
  - `VenuePolicy` — view, create, update, delete, block dates
  - `BookingPolicy` — view, update, override status, cancel
  - `ServicePolicy` — view, create, update, delete
  - `ReportPolicy` — view, export
  - `ThemePolicy` — view, update (gated by tier permission)
  - `StaffPolicy` — invite, update role, remove
  - `CheckinPolicy` — perform scan
- [ ] Create FormRequest base class `TenantFormRequest` — auto-injects tenant context, runs tier permission check
- [ ] Create individual FormRequests for every mutating endpoint (one per controller action)
- [ ] Write `RoleController` (tenant admin only) — CRUD for custom roles, assign/revoke permissions
- [ ] Write `StaffController` — invite staff by email, assign role, list, remove
- [ ] Create `PermissionSyncService` — when tier changes for a tenant, reconciles spatie permissions against new tier allowances, removes permissions that are no longer included

---

## BLOCK 5 — Tenant: Guest Session & Cart
> Foundation of the customer booking flow. OTP auth depends on this.

- [ ] Create `GuestSession` model with `GuestSessionObserver`
- [ ] Create `ResolveGuestSession` middleware:
  - Reads `X-Guest-Token` header
  - Validates against tenant DB (not central)
  - Creates new session if missing/expired
  - Binds to service container
  - Appends `X-Guest-Token` to every response including error responses
- [ ] Apply `ResolveGuestSession` to all tenant API routes (including authenticated ones)
- [ ] Configure CORS: `exposed_headers: ['X-Guest-Token']`
- [ ] Create `GuestCartService`:
  - `getCart(GuestSession): array`
  - `addItem(GuestSession, array $item): array`
  - `removeItem(GuestSession, string $key): array`
  - `clearCart(GuestSession): void`
  - Cart stored in `guest_sessions.cart` JSON — server is source of truth
- [ ] Create `GuestCartController`:
  - `GET /guest/cart`
  - `POST /guest/cart/add` — FormRequest validates `bookable_type`, `bookable_id`, `quantity`
  - `DELETE /guest/cart/{key}`
  - `DELETE /guest/cart`
- [ ] Create `BookingDraftController`:
  - `POST /guest/booking-draft` — creates draft from current cart state, validates venue+date availability
  - `PATCH /guest/booking-draft/{id}` — update guest count, notes; recalculates total
- [ ] Implement draft status state machine (one-directional): `draft → pending_auth → converted`, `draft/pending_auth → abandoned`
- [ ] Write `GuestSessionPruneCommand` — scheduled weekly, deletes expired anonymous sessions with no converted bookings
- [ ] Write integration test: full cart lifecycle (add → update → draft → abandon)

---

## BLOCK 6 — Tenant: Venues & Services (Public Read APIs)
> Required before cart can add valid items.

- [ ] Create `Venue` model, `VenuePackage` model, `VenueBranch` model
- [ ] Create `AvailabilityBlock` model with scope `blockedDatesForMonth(int $year, int $month)`
- [ ] Create `Service` model, `ServicePackage` model
- [ ] Fetch `ServiceCategory` from central DB using `CentralConnection` — categories are globally defined, not per-tenant
- [ ] Create `VenueController` (public):
  - `GET /venues` — list with filters: city, guests, date, page, per_page
  - `GET /venues/{id}` — full detail with packages and active branch info
- [ ] Create `VenueAvailabilityController`:
  - `GET /venues/{id}/availability?month=YYYY-MM` — returns blocked dates array
- [ ] Create `ServiceController` (public):
  - `GET /services` — list with category filter, pagination
  - `GET /services/{id}` — full detail
- [ ] Create `ServiceCategoryController` — reads from central DB:
  - `GET /service-categories` — all active categories
- [ ] Apply `VenuePolicy@view` and `ServicePolicy@view` — ensures only active, tenant-owned records are returned
- [ ] Create API Resources: `VenueResource`, `VenueDetailResource`, `ServiceResource` — never expose raw models
- [ ] Write unit tests for availability scope edge cases (month boundary, leap year)

---

## BLOCK 7 — Tenant: OTP Auth & Booking Conversion
> The critical path. Booking creation is only possible through this flow.

- [ ] Create `OtpService`:
  - `generateAndStore(string $phone): string` — 6-digit code, bcrypt-hashed in Redis, TTL 600s
  - `verify(string $phone, string $code): bool` — checks hash, increments attempt counter before check
  - `rateLimit(string $phone): void` — max 3 requests per phone per hour
  - Never returns plain OTP — dispatches SMS job only
- [ ] Create `SendOtpSmsJob` — dispatched to `notifications` queue, uses `SmsService` abstraction
- [ ] Create `SmsService` interface with `VonageDriver` implementation — configurable via `SMS_PROVIDER` env
- [ ] Create `OtpController`:
  - `POST /guest/checkout/request-otp` — FormRequest validates phone (Egyptian E.164), checks draft ownership, rate limit, max 3 requests per draft
  - `POST /guest/checkout/confirm-otp` — FormRequest validates draft status = `pending_auth`, calls `OtpService::verify`
- [ ] Create `BookingConversionService` — runs inside a single DB transaction:
  1. Lock venue+date row (`SELECT FOR UPDATE`) to prevent double booking
  2. Verify date still available
  3. Find or create `User` by phone (with race condition handling via unique constraint catch)
  4. Create `Booking` from draft — generate reference `QN-YYYY-XXXXXX`
  5. Create `BookingItem` rows from draft items snapshot (prices frozen from snapshot)
  6. Set `guest_bookings.status = 'converted'`
  7. Link `guest_sessions.user_id`
  8. Set `users.phone_verified_at`
  9. Clear guest cart
  10. After commit: issue Sanctum token, dispatch `GenerateQrCodeJob`, dispatch `SendBookingConfirmationSmsJob`
- [ ] Implement phone normalization utility (all 6 rules from spec)
- [ ] Create `BookingController` (authenticated customer):
  - `GET /bookings` — list customer's own bookings
  - `GET /bookings/{id}` — detail with QR image path
  - `POST /bookings/{id}/cancel` — only if status allows
- [ ] Write integration test: full OTP flow (request → verify → booking created → token returned)
- [ ] Write test: double booking prevention (concurrent requests for same venue+date)

---

## BLOCK 8 — Tenant: QR Code Generation & Check-in
> Depends on Block 7 (booking must exist before QR can be generated).

- [ ] Install `SimpleSoftwareIO/QrCode` package
- [ ] Create `GenerateQrCodeJob` (dispatched to `qr-delivery` queue after booking conversion):
  - Generates unique `qr_token` (UUID)
  - Renders QR image from `qr_token`
  - Stores to `storage/app/public/qr/{tenant_id}/{booking_id}.png`
  - Updates `bookings.qr_token` and `bookings.qr_image_path`
- [ ] Create `CheckinController`:
  - `POST /staff/checkin` — receives `qr_token`, validates, sets `checked_in_at`, returns outcome
  - `GET /staff/checkin/log` — paginated audit log with filters
- [ ] Implement `CheckinAuditLogger` — synchronous write (never queued), catches own exceptions, logs to application error log on failure
- [ ] Implement all 6 scan outcomes: `success`, `already_checked_in`, `not_found`, `wrong_venue`, `cancelled`, `not_confirmed`
- [ ] Apply `CheckinPolicy` — only `checkin_staff`, `branch_manager`, `tenant_admin` can scan
- [ ] Create `RegenerateQrJob` — triggered by staff action, invalidates old `qr_token`, generates new one
- [ ] Write tests for each scan outcome

---

## BLOCK 9 — Tenant: Payment (Paymob Integration)
> Depends on Block 7 (confirmed booking must exist before payment can be initiated).

- [ ] Create `config/paymob.php` with all required keys
- [ ] Create `PaymobService`:
  - `createOrder(Booking): array` — Paymob order creation API call
  - `createPaymentKey(array $order, string $method): string` — payment key for iframe
  - `verifyWebhookHmac(array $payload, string $hmac): bool`
- [ ] Create `PaymentController`:
  - `POST /payments/initiate` — FormRequest validates `booking_id` (owned by current user), `method`; calls `PaymobService::createOrder`; creates `Payment` row; returns iframe URL or redirect URL
  - `GET /payments/{id}/status` — returns current payment status for frontend polling
- [ ] Create `PaymobWebhookController`:
  - `POST /payments/webhook/paymob` — HMAC-SHA512 verification first; log to `payment_webhook_logs`; idempotency check; update `payments.status` and `bookings.payment_status` in one transaction; always return HTTP 200
- [ ] Implement `StalePaymentCheckCommand` — scheduled every 2 hours, flags `pending` payments older than 2 hours
- [ ] Configure Paymob return URLs in `.env.example`
- [ ] Write test: webhook idempotency (same event delivered twice → second is ignored cleanly)
- [ ] Write test: HMAC verification rejects invalid signatures

---

## BLOCK 10 — Tenant: Theme System
> Depends on Block 4 (tier permissions gate what can be customized). Required before frontend theming works.

- [ ] Create `ThemeSetting` model (one row per tenant, upsert pattern)
- [ ] Define `ThemeSettingSchema` — validates theme JSON structure:
  - `template_slug` — one of: `classic-gold`, `modern-dark`, `rose-white`, `emerald-garden`, `royal-blue`
  - `primary_color` — hex string, sanitized
  - `accent_color` — hex string
  - `logo_url` — storage URL after upload
  - `favicon_url` — storage URL after upload
  - `brand_name` — string, max 60
  - `tagline` — string nullable, max 120
  - `font_heading` — enum of allowed fonts
  - `font_body` — enum of allowed fonts
  - `sections_visible` — array of section slugs (tier-gated)
  - `sections_order` — array (tier-gated, `can_reorder_sections` permission)
  - `custom_css` — string nullable (tier-gated, `can_inject_css` permission, sanitized on save)
  - `hero_image_url` — storage URL
  - `hero_heading` — string nullable
  - `hero_cta_label` — string nullable
  - `stats` — array of `{label, value}` objects
  - `contact` — `{phone, whatsapp, instagram, facebook, address, maps_url}`
  - `sms_confirmation_template` — string with merge fields (tier-gated)
  - `show_platform_badge` — bool (false requires `can_remove_platform_badge` permission)
  - `custom_domain` — string nullable (requires `can_use_custom_domain` permission)
- [ ] Create `ThemeController`:
  - `GET /theme` — public endpoint, no auth required — returns resolved theme for current tenant domain
  - `GET /staff/theme` — same but includes editable fields and tier permission flags
  - `PUT /staff/theme` — FormRequest validates against `ThemeSettingSchema` AND checks tier permissions for gated fields; applies `ThemePolicy@update`
- [ ] Create `ThemeImageUploadController`:
  - `POST /staff/theme/upload/logo`
  - `POST /staff/theme/upload/favicon`
  - `POST /staff/theme/upload/hero`
  - Each: validates file type and size, stores to `storage/app/public/themes/{tenant_id}/`, returns URL
- [ ] Create `CustomCssSanitizer` — strips `<script>`, `javascript:`, event handlers, `@import` from custom CSS
- [ ] Cache `GET /theme` response in Redis with tenant-scoped key, TTL 5 minutes, invalidate on theme update
- [ ] Apply tier permission check in `ThemeFormRequest` — if field requires permission tenant doesn't have, return 403 with `permission_required` error code

---

## BLOCK 11 — Tenant: Staff Admin APIs
> Depends on Block 4 (roles), Block 6 (venues), Block 7 (bookings). Used by tenant admin dashboard.

- [ ] Create `DashboardController`:
  - `GET /staff/dashboard` — 8 KPIs: total bookings, confirmed today, revenue this month, pending payments, upcoming events, check-ins today, avg rating, active venues
  - `GET /staff/dashboard/upcoming` — next 10 upcoming bookings with customer and venue info
- [ ] Create `StaffBookingController`:
  - `GET /staff/bookings` — search, filter (status, date range, venue, branch), pagination
  - `GET /staff/bookings/{id}` — full detail
  - `PATCH /staff/bookings/{id}` — update notes, guest count (FormRequest + BookingPolicy)
  - `POST /staff/bookings/{id}/override-status` — requires `tenant_admin` role, logs reason
  - `POST /staff/bookings/{id}/qr` — regenerate QR
- [ ] Create `StaffVenueController`:
  - `GET /staff/venues` — list tenant's venues
  - `PATCH /staff/venues/{id}` — update details, toggle active
  - `POST /staff/venues/{id}/block-date` — add availability block
  - `DELETE /staff/venues/{id}/block-date/{date}` — remove block
- [ ] Create `ReportController`:
  - `GET /staff/reports/revenue` — revenue by period (daily/weekly/monthly), per-venue breakdown
  - `POST /staff/reports/export` — CSV/Excel export (tier-gated by `can_export_reports` permission)
- [ ] Create `BranchController`:
  - `GET /staff/branches` — list tenant's branches
  - `POST /staff/branches` — create branch (tier-gated by `max_branches` limit)
  - `PATCH /staff/branches/{id}` — update branch
  - `DELETE /staff/branches/{id}` — deactivate
- [ ] Apply `BookingPolicy`, `VenuePolicy`, `ReportPolicy` to all above controllers
- [ ] Write `BranchLimitCheck` — validates current branch count against `max_branches` tier permission before allowing creation

---

## BLOCK 12 — Tenant: Service Provider Features
> Depends on Block 4 (service_provider role), Block 6 (services), Block 11 (booking view).

- [ ] Create `ServiceProviderController` (service_provider role only):
  - `GET /provider/services` — list own services
  - `POST /provider/services` — create new service listing
  - `PATCH /provider/services/{id}` — update listing
  - `DELETE /provider/services/{id}` — deactivate
  - `GET /provider/bookings` — bookings that include their service as an add-on
  - `GET /provider/calendar` — date view of booked dates for their services
  - `GET /provider/earnings` — earnings summary (requires payment records linked to their services)
- [ ] Create `ServiceProviderApprovalController` (tenant_admin role):
  - `GET /staff/service-providers` — list all providers on this tenant
  - `POST /staff/service-providers/{id}/approve`
  - `POST /staff/service-providers/{id}/suspend`
- [ ] Apply `ServicePolicy` — service providers can only modify their own services
- [ ] Verify `can_use_service_providers` tier permission is checked before any provider-facing endpoint resolves

---

## BLOCK 13 — Central: Super Admin Dashboard APIs
> Depends on Blocks 2, 3. Used by platform owners to manage all tenants.

- [ ] Create `CentralAdminMiddleware` — all `/central/*` routes require `CentralAdmin` auth
- [ ] Create `Central\TenantController`:
  - Full CRUD with subscription management
  - `GET /central/tenants` — paginated with subscription status, revenue, booking count
  - `POST /central/tenants/{id}/impersonate` — generates a time-limited tenant_admin token for support purposes
- [ ] Create `Central\TierController`:
  - `GET /central/tiers` — list all tiers
  - `POST /central/tiers` — create new tier
  - `PATCH /central/tiers/{id}` — update tier metadata
  - `DELETE /central/tiers/{id}` — deactivate (cannot delete if tenants are subscribed)
- [ ] Create `Central\TierPermissionController`:
  - `PUT /central/tiers/{id}/permissions` — replace entire permission set for a tier
  - `PATCH /central/tiers/{id}/permissions/{key}` — update a single permission value
- [ ] Create `Central\ServiceCategoryController`:
  - Full CRUD on service categories (stored in central DB)
  - `PATCH /central/service-categories/{id}/reorder` — drag-to-order sort
- [ ] Create `Central\RevenueController`:
  - `GET /central/revenue` — aggregated revenue across all tenants (reads tenant DBs via loop or read replicas)
  - `GET /central/revenue/by-tenant` — per-tenant breakdown
- [ ] Create `Central\PermissionKeyRegistry` — single source of truth for all valid permission keys; prevents typos in tier permission CRUD

---

## BLOCK 14 — Queue Workers, Scheduled Commands & System Hardening
> Depends on all preceding blocks. Final hardening before production.

- [ ] Configure Supervisor for 3 named queues: `notifications`, `qr-delivery`, `admin-alerts`
- [ ] Create `SendBookingConfirmationSmsJob` — dispatched to `notifications` after booking conversion; uses tenant's custom SMS template if set and tier permits
- [ ] Create `SendAdminNewBookingAlertJob` — dispatched to `admin-alerts`, notifies tenant_admin of new booking
- [ ] Register all scheduled commands in `Console\Kernel`:
  - `guest:prune-sessions` — weekly
  - `payments:check-stale` — every 2 hours
  - `tenants:check-subscription-expiry` — daily, flags past-due subscriptions
- [ ] Implement tenant-aware queue context — jobs carry `tenant_id`, bootstrap correct tenant DB on pickup
- [ ] Configure Redis for two use cases: session/cache (DB 0) and queues (DB 1)
- [ ] Add `RateLimiter` definitions in `AppServiceProvider`:
  - `otp-request`: 3 per phone per hour
  - `checkin-scan`: 60 per staff user per minute
  - `api-guest`: 120 per IP per minute
- [ ] Add system invariant assertions (fail-fast checks on app boot in non-production)
- [ ] Configure structured logging — every API request logs: tenant_id, user_id, route, duration_ms, status_code
- [ ] Write smoke test suite covering all system invariants from spec section 11
- [ ] Configure `.env.example` with all required variables documented

---

## BLOCK 15 — Deployment Configuration
> Last block. All features complete before this begins.

- [ ] Configure Nginx for multi-tenant subdomain routing — wildcard `*.platform.com` → Laravel
- [ ] Configure Nginx for custom domain pass-through — `custom-domain.com` → same Laravel instance with host header
- [ ] Write custom domain DNS verification flow:
  - `DomainVerificationController` — generates TXT record challenge, verifies via DNS lookup
  - Cron: `domains:verify-pending` — checks unverified custom domains daily
- [ ] Configure SSL: wildcard cert for `*.platform.com` + per-custom-domain via Let's Encrypt
- [ ] Create Tenant onboarding Artisan command: `tenant:provision {name} {email} {tier}` — for manual provisioning
- [ ] Write deployment checklist:
  - Central DB migrated
  - Queue workers running
  - Redis connected
  - S3/storage configured
  - Paymob webhook URL registered
  - SMS provider credentials set
  - Default tiers seeded
- [ ] Configure Sentry (or equivalent) with tenant_id tag on all errors

---

## Dependency Map

```
BLOCK 1 (Foundation)
  └── BLOCK 2 (Tiers & Permissions)
        └── BLOCK 3 (Tenant Provisioning)
              └── BLOCK 4 (Auth & Roles)            ← tenant work begins here
                    ├── BLOCK 5 (Guest Session)
                    │     └── BLOCK 6 (Venues & Services)
                    │           └── BLOCK 7 (OTP & Booking)
                    │                 ├── BLOCK 8 (QR & Check-in)
                    │                 └── BLOCK 9 (Payments)
                    ├── BLOCK 10 (Theme System)       ← parallel to 5-9
                    └── BLOCK 11 (Staff Admin APIs)   ← depends on 6 & 7
                          ├── BLOCK 12 (Service Providers)
                          └── BLOCK 13 (Central Admin APIs) ← depends on 2 & 3
BLOCK 14 (Hardening)       ← depends on all above
BLOCK 15 (Deployment)      ← last
```

---

## Architecture Rules

### Service Layer — mandatory

All business logic lives in service classes under `app/Services/`. Controllers are thin HTTP adapters only.

**Controllers must only:**
- Resolve the incoming request (via FormRequest or `$request`)
- Call one service method
- Return a response or API Resource

**Controllers must never contain:**
- Database queries
- Eloquent model interactions (beyond passing IDs to a service)
- Conditional business logic (if/else based on domain state)
- Transaction management
- Event dispatching
- Job dispatching

**Service class rules:**
- One service per domain concept: `OtpService`, `BookingConversionService`, `TenantProvisioningService`, `PaymobService`, etc.
- Services live in `app/Services/` (central services in `app/Services/Central/`, tenant services in `app/Services/Tenant/`)
- Services may call other services, repositories, or models directly
- Services own all `DB::transaction()` blocks
- Services dispatch events and jobs
- Services are injected via constructor — never instantiated with `new` in controllers

**Example of correct structure:**
```
OtpController@confirm   →   OtpService::verify()
                                  └── BookingConversionService::convertDraft()
                                            └── DB::transaction(...)
                                            └── event(BookingCreated)
                                            └── Bus::dispatch(GenerateQrCodeJob)
```

---

## Notes

- Blocks 5–9 are the core booking flow and must be completed and tested before any dashboard work begins
- Blocks 10 and 11 can be worked in parallel with Blocks 5–9 once Block 4 is complete
- Block 12 (Service Providers) and Block 13 (Central Admin) can be worked in parallel once their respective dependencies are done
- Never expose raw Eloquent models in API responses — all responses go through API Resources
- Every mutating endpoint must have a corresponding FormRequest — no validation in controllers
- Every endpoint that modifies data belonging to a tenant must go through a Policy — no manual `tenant_id` checks in controllers
