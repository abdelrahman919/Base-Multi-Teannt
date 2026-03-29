# Qasr El Nile — Full Project Context

**This file is the single source of truth for any AI agent or developer joining this project.**
Read this before reading any other file. It explains what the app is, what it must become, every architectural decision made, and why.

---

## 1. What This App Is

**Qasr El Nile** is a SaaS wedding booking platform operating on a white-label, multi-tenant model. Each tenant is a wedding venue operator, vendor group, or hospitality company that gets their own completely isolated instance of the platform — their own subdomain (or custom domain), their own database, their own staff, their own branding. Customers who book through `vendor-a.platform.com` will never know `vendor-b.platform.com` exists on the same infrastructure.

The platform is primarily targeting the Egyptian market. The customer-facing UI is Arabic-first, right-to-left, and prices are in Egyptian Pounds (EGP). The staff/admin interfaces are also Arabic. The platform operator (the company that owns the SaaS) manages everything from a separate central admin panel.

---

## 2. Business Model

The platform earns revenue in two ways:
1. **Monthly subscription fees** from tenants — vendors pay a recurring fee to use the platform. Different tiers unlock different features. Tiers are defined and managed dynamically by the platform owner.
2. **Platform fee per booking** — a percentage added on top of each booking (configurable per tenant or per tier).

Tenants never see each other. From a tenant's perspective, this is their own private booking software. The white-label nature is the core product.

---

## 3. Who Uses the App — User Types

### 3.1 Customers (Wedding Bookers)
- Browse the tenant's venue(s), select a hall, choose a package, add services
- Authenticate via **phone OTP only** — no account required, no password, no signup form
- The OTP step happens at checkout, framed as "confirm your booking" not "create an account"
- After OTP, a `customer` role user is auto-created or linked to existing phone number
- Customers can view their booking history and download/share their QR code
- Customers on one tenant have no relationship to any other tenant

### 3.2 Tenant Staff (Vendor-Side Users)
Multiple roles exist within a tenant. Roles are dynamic — tenant admins can create custom roles and assign permissions granularly. Default roles seeded on provisioning:

| Role | Scope |
|---|---|
| `tenant_admin` | Full access within their tenant |
| `branch_manager` | Manage assigned branches only |
| `checkin_staff` | Scan QR codes, read-only booking view |
| `service_provider` | Manage own services, view bookings containing their service |
| `reporting_only` | Read-only reports and dashboard |

Staff authenticate via **email + password** only. The customer OTP flow and the staff login flow are completely separate and must never cross.

### 3.3 Service Providers
A sub-type of tenant user. These are photographers, makeup artists, dress designers, decorators, transport providers, etc. that are registered on a tenant's platform. They have their own dashboard where they:
- List and manage their services
- See which bookings include their service as an add-on
- View their calendar of booked dates
- Track earnings from their services

Service providers are approved/suspended by the tenant admin. Whether a tenant can have service providers at all is controlled by their subscription tier (`can_use_service_providers` permission).

### 3.4 Central Admins (Platform Owners)
The company that owns and operates the SaaS. They have a completely separate admin panel (served on a different subdomain, e.g. `admin.platform.com`) with its own authentication. They:
- Create and manage tenants
- Define subscription tiers and their permissions (no code deployment needed — all via dashboard)
- Manage global service categories (e.g. photography, makeup, catering — available to all tenants)
- View cross-tenant revenue and analytics
- Suspend/restore tenants
- Impersonate a tenant admin for support purposes

---

## 4. Multi-Tenancy Architecture

### 4.1 Approach: Hybrid (Central DB + Per-Tenant DB)
**Package:** `stancl/tenancy` v3

This is not a single-database multi-tenancy implementation. Each tenant gets their own isolated database. The `stancl/tenancy` package manages DB switching transparently per request based on the incoming domain/subdomain.

**Why not single DB:** The platform is expected to have a large number of tenants and high booking volume. Isolation matters for security, performance, and the ability to eventually move large tenants to dedicated servers.

**Why not pure DB-per-tenant with no central:** Several data types are genuinely global and must be consistent across all tenants without sync jobs:
- Subscription tiers and their permission definitions
- Service categories (globally defined, available to all tenants)
- Central admin accounts
- Billing/subscription records
- DNS/domain mappings

**The split:**

```
Central DB (always accessible, uses CentralConnection trait)
├── tenants
├── domains
├── subscription_tiers
├── tier_permissions
├── tenant_subscriptions
├── service_categories
├── central_admins
└── central_admin_personal_access_tokens

Tenant DB (switched per request via stancl/tenancy)
├── users + personal_access_tokens
├── venues, venue_packages, venue_branches
├── services, service_packages
├── guest_sessions, guest_bookings
├── bookings, booking_items
├── payments, payment_webhook_logs
├── availability_blocks
├── checkin_audit_logs
├── theme_settings
└── roles, permissions (spatie/permission tables, scoped per tenant)
```

### 4.2 Tenant Identification
Tenants are identified by the incoming request hostname:
- Subdomain: `tenantslug.platform.com` → resolves to that tenant's DB
- Custom domain: `their-own-domain.com` → same resolution via domain mapping table in central DB

The `InitializeTenancyByDomain` middleware handles this automatically.

### 4.3 Tenant Provisioning
When a new tenant is created (by a central admin):
1. A `Tenant` row is created in the central DB
2. A `Domain` row is created (subdomain mapping)
3. `TenantCreated` event fires → listener creates the tenant's DB
4. Tenant migrations run on the new DB
5. Default roles seeded (via spatie/permission in tenant DB)
6. Default theme_settings row inserted (Starter template)
7. Initial `tenant_admin` user created in tenant DB
8. `tenant_subscriptions` row created with chosen tier
9. Credentials returned to central admin

This entire sequence is a single `TenantProvisioningService`. If any step fails, partial state is rolled back.

---

## 5. Subscription Tiers & Permissions

### 5.1 Tier Design
Tiers are stored in the central DB (`subscription_tiers` table). Each tier has a set of permissions stored in `tier_permissions` as key-value pairs where the value is JSON (supports booleans, integers, and arrays).

**Tiers are fully dynamic.** Central admins can:
- Create new tiers
- Change the name, price, description of existing tiers
- Add or remove permissions from a tier
- Reorder tiers
- No code deployment needed for any of this

Default tiers (Starter, Professional, Premium, Enterprise) are seeded on first deployment.

### 5.2 Permission Keys Registry
All valid permission keys are defined in a single `PermissionKeyRegistry` class (single source of truth). Current keys:

| Key | Type | Description |
|---|---|---|
| `max_branches` | int | Maximum number of venue branches |
| `max_staff_accounts` | int | Maximum staff user count |
| `can_use_custom_domain` | bool | Allow mapping a custom domain |
| `can_inject_css` | bool | Allow custom CSS in theme editor |
| `can_reorder_sections` | bool | Allow drag-to-reorder homepage sections |
| `can_customize_sms_template` | bool | Allow custom OTP/confirmation SMS text |
| `can_remove_platform_badge` | bool | Hide "Powered by [platform]" footer badge |
| `can_use_service_providers` | bool | Enable service provider sub-accounts |
| `can_export_reports` | bool | Allow CSV/Excel export of reports |
| `template_access` | array | List of theme template slugs available |
| `max_gallery_images` | int | Gallery image upload limit per venue |
| `analytics_retention_days` | int | How far back reports can query |

### 5.3 Permission Enforcement
- **Backend:** A `TenantPermissionService` resolves a tenant's active tier permissions from the central DB (cached in Redis, 1-hour TTL, invalidated on tier change). A `CheckTierPermission` middleware and a `HasTierPermission` Gate enforce this on API routes. Every mutating endpoint that is tier-gated also checks in its `FormRequest`.
- **Frontend:** The resolved permission set is included in the `GET /theme` (or `GET /auth/me`) API response and stored in the Zustand store. A `useTierFeature(key)` hook and a `<FeatureGate feature="...">` component handle all conditional rendering. The frontend checks are UX only — backend enforcement is the source of truth.

### 5.4 Role Permissions (Within Tenant)
Separate from tier permissions. These are spatie/laravel-permission roles and permissions scoped to the tenant DB. Tenant admins can:
- Create custom roles (e.g. "marketing manager", "sales agent")
- Assign any combination of permissions to a role
- Invite staff and assign roles
- The available permissions a tenant can assign are bounded by what their tier allows

---

## 6. Core Booking Flow (Customer Journey)

This is the original purpose of the app and must remain intact regardless of other changes.

```
1. Customer lands on tenant's domain
2. Browses tenant's venue(s) — halls listing → hall detail
3. Selects a package + date on the availability calendar
4. Adds to cart (creates/updates server-side guest session)
5. Optionally adds service add-ons (photography, makeup, etc.)
6. Goes to cart → reviews booking plan, adjusts guest count
7. Proceeds to checkout → enters name + phone
8. Receives SMS OTP → enters 6-digit code
9. OTP confirmed → booking created, Sanctum token issued
10. Redirected to payment page
11. Selects payment method (card/wallet/cash/installment)
12. Paymob payment processed
13. Booking confirmed → QR code generated
14. Success page with QR code → download/share/print
```

### Key invariants of this flow (must never be violated):
- `bookings.user_id` is non-nullable — a booking can only exist after OTP confirmation
- Cart snapshot prices are frozen at add-to-cart time — live price changes don't affect in-progress bookings
- Draft status transitions are one-directional and terminal states cannot be reversed
- The `X-Guest-Token` header must be returned on every API response including errors
- OTP is stored bcrypt-hashed in Redis, never plain text, never returned in any API response
- Every check-in scan produces a `checkin_audit_logs` row synchronously (never queued)
- Paymob webhook always returns HTTP 200 to prevent retries causing double-processing

---

## 7. Guest Session System

Before OTP, customers are anonymous. The guest session system enables cart persistence without accounts.

- Every API request without a valid `X-Guest-Token` gets one auto-created and returned in the response header
- Cart is stored server-side in `guest_sessions.cart` JSON — the server is the source of truth, not localStorage
- Guest sessions expire 30 days from creation (fixed, not extended on activity)
- When OTP is confirmed, the guest session's `user_id` is set and the cart is cleared
- A weekly scheduled job prunes expired anonymous sessions with no converted bookings

---

## 8. Authentication — Two Completely Separate Flows

### Customer Auth (Phone OTP)
- Entry point: `/checkout` page — framed as "confirm your booking" not "sign in"
- `POST /guest/checkout/request-otp` — takes phone + draft_id, sends SMS, stores hashed OTP in Redis (TTL 600s)
- `POST /guest/checkout/confirm-otp` — verifies OTP, creates/links user, creates booking, returns Sanctum token
- Phone normalization handles all Egyptian mobile number formats (E.164: `+201XXXXXXXXX`)
- Max 3 OTP requests per draft (4th → draft abandoned)
- Max 5 verification attempts per OTP
- Rate limit: 3 OTP requests per phone per hour

### Staff Auth (Email + Password)
- Entry point: `/auth` page (dedicated staff login, no relation to customer checkout)
- `POST /auth/login` — email + password → Sanctum token + user with role
- Frontend rejects any token where `user.role === 'customer'`
- Staff and customer tokens are in separate Sanctum token tables (central admin tokens are in a third separate table)

**These two auth surfaces must never share code paths or middleware.**

---

## 9. Theme & UI Customization System

Each tenant can customize their customer-facing interface. The degree of customization available depends on their subscription tier.

### 9.1 What Can Be Customized

| Feature | Minimum Tier |
|---|---|
| Brand color, logo, brand name | Starter |
| Template selection (3 templates) | Starter |
| Hero image + headline + CTA label | Professional |
| Typography (heading + body font) | Professional |
| All 5 templates | Professional |
| Section show/hide | Premium |
| Custom confirmation SMS template | Premium |
| Remove "Powered by" badge | Premium |
| Section drag-to-reorder | Premium |
| Custom domain | Enterprise |
| Custom CSS injection | Enterprise |

### 9.2 The 5 Templates
Templates are predefined CSS variable sets. Selecting a template replaces the entire color/font configuration in one click but does not overwrite custom values the tenant set manually.

| Slug | Description |
|---|---|
| `classic-gold` | Current design — gold/ivory/charcoal, Playfair + Cairo |
| `modern-dark` | Charcoal backgrounds, minimal accent, Inter + Cairo |
| `rose-white` | Blush pink, white cards, Tajawal + Cormorant |
| `emerald-garden` | Deep green, cream background, Almarai + Playfair |
| `royal-blue` | Navy + silver, formal, Cairo + Georgia |

### 9.3 Theme Storage & Delivery
- Stored in `theme_settings` table in the tenant DB (one row, upsert pattern)
- `GET /theme` is a public unauthenticated endpoint — returns the full resolved theme config for the current tenant
- Response is cached in Redis (tenant-scoped key, 5-minute TTL)
- Cache is invalidated on every `PUT /staff/theme` save
- Custom CSS is sanitized on save — strips `<script>`, `javascript:`, event handlers, `@import`

### 9.4 Theme Customizer UI
A split-pane editor in the tenant admin dashboard:
- Left panel: all controls (template gallery, color pickers, font selectors, logo upload, section manager, CSS editor)
- Right panel: live iframe preview of the customer-facing site with unsaved changes applied in real time via CSS variable injection over `postMessage`
- Viewport switcher: desktop / tablet / mobile
- Features locked by tier show lock icons — clicking them shows an upgrade prompt

---

## 10. Venue & Branch Structure

A tenant can have multiple venues. Each venue can have multiple branches. Each branch has its own independent availability calendar.

- `venues` — the main venue entity (name, description, city, amenities, gallery, rating)
- `venue_branches` — physical locations or halls within a venue (each with its own capacity, address, calendar)
- `venue_packages` — pricing packages attached to a venue (e.g. Silver Package 200 guests, Gold Package 350 guests)
- `availability_blocks` — blocked dates per branch (booked, maintenance, manual block)

The number of branches a tenant can create is controlled by `max_branches` tier permission.

---

## 11. Service Provider System

Service providers are a special user type within a tenant. They are separate from venue bookings but can be added as add-ons to a booking.

- Service providers register on the tenant's platform (or are invited by tenant admin)
- They need approval from tenant admin before their services are visible
- Their services appear in the customer-facing services marketplace
- When a customer adds a service to their cart, it links the service provider to that booking
- Service providers have a dashboard showing their bookings, calendar, and earnings
- This entire feature is behind the `can_use_service_providers` tier permission

---

## 12. Payment System (Paymob)

Paymob is the payment gateway (Egyptian market standard).

**Supported methods:** Card, mobile wallet (Vodafone Cash, etc.), cash deposit, installment

**Flow:**
1. `POST /payments/initiate` — creates Paymob order, returns iframe URL or redirect URL
2. Customer pays via Paymob hosted page or inline iframe
3. Paymob sends webhook `POST /payments/webhook/paymob` — HMAC-SHA512 verified
4. Webhook handler updates booking and payment status in one transaction
5. Frontend polls `GET /payments/{id}/status` every 3s (up to 10 attempts) as fallback

**Critical webhook rules:**
- Always return HTTP 200 (Paymob retries on non-200 → double processing risk)
- Idempotent — if already succeeded, log duplicate and return silently
- Log everything to `payment_webhook_logs`
- Outer try/catch must never be removed

---

## 13. QR Check-in System

Each confirmed booking gets a unique QR code for physical event check-in.

- QR token is a UUID generated after booking confirmation
- QR image generated via `SimpleSoftwareIO/QrCode`, stored in tenant storage
- Staff scan QR with a phone camera or hardware scanner via the check-in page
- The check-in PWA (`checkin-pwa/`) is a standalone vanilla HTML/JS app deployed separately — it's a simpler scanner interface optimized for tablets/phones used at event entrances
- Every scan attempt (success or failure) produces a `checkin_audit_logs` row synchronously — this is a system invariant, never queue this write
- Scan outcomes: `success`, `already_checked_in`, `not_found`, `wrong_venue`, `cancelled`, `not_confirmed`

---

## 14. Central Admin Capabilities

Served at a separate subdomain (e.g. `admin.platform.com`). Central admins authenticate with their own token table, completely separate from tenant tokens.

**What central admins can do:**
- Create tenants (triggers full provisioning flow)
- Suspend / restore tenants
- Change a tenant's subscription tier
- Impersonate a tenant admin (time-limited token for support)
- Add/edit/delete subscription tiers and their permissions — no code deployment needed
- Manage global service categories (available to all tenants)
- View platform-wide revenue across all tenants
- Manage custom domain verifications

---

## 15. Background Jobs & Scheduled Commands

**Queue workers (3 named queues, run via Supervisor):**

| Queue | Purpose |
|---|---|
| `notifications` | OTP SMS dispatch, booking confirmation SMS |
| `qr-delivery` | QR code generation after booking confirmation |
| `admin-alerts` | New booking alerts to tenant admin |

All jobs carry `tenant_id` and bootstrap the correct tenant DB on pickup.

**Scheduled commands:**

| Command | Schedule | Purpose |
|---|---|---|
| `guest:prune-sessions` | Weekly | Delete expired anonymous sessions with no converted bookings |
| `payments:check-stale` | Every 2 hours | Flag pending payments older than 2 hours for manual review |
| `tenants:check-subscription-expiry` | Daily | Flag past-due tenant subscriptions |
| `domains:verify-pending` | Daily | Check unverified custom domain DNS records |

---

## 16. API Structure Overview

### Public tenant routes (no auth — X-Guest-Token only)
```
GET  /api/venues
GET  /api/venues/{id}
GET  /api/venues/{id}/availability
GET  /api/services
GET  /api/service-categories          ← reads from central DB
GET  /api/theme                        ← returns tenant theme config (cached)
GET  /api/guest/cart
POST /api/guest/cart/add
DELETE /api/guest/cart/{key}
DELETE /api/guest/cart
POST /api/guest/booking-draft
PATCH /api/guest/booking-draft/{id}
POST /api/guest/checkout/request-otp
POST /api/guest/checkout/confirm-otp
```

### Authenticated customer routes (Bearer token)
```
GET  /api/bookings
GET  /api/bookings/{id}
POST /api/bookings/{id}/cancel
POST /api/payments/initiate
GET  /api/payments/{id}/status
GET  /api/auth/me
POST /api/auth/logout
```

### Staff routes (Bearer token + role check)
```
GET  /api/staff/dashboard
GET  /api/staff/dashboard/upcoming
GET/PATCH /api/staff/bookings
GET/PATCH /api/staff/bookings/{id}
POST /api/staff/bookings/{id}/override-status
POST /api/staff/bookings/{id}/qr
POST /api/staff/checkin
GET  /api/staff/checkin/log
GET/PATCH /api/staff/venues
POST /api/staff/venues/{id}/block-date
DELETE /api/staff/venues/{id}/block-date/{date}
GET  /api/staff/reports/revenue
POST /api/staff/reports/export           ← tier-gated
GET/POST/PATCH/DELETE /api/staff/branches
GET/PUT  /api/staff/theme
POST /api/staff/theme/upload/{type}
GET/POST/PATCH/DELETE /api/staff/roles
GET/POST/PATCH/DELETE /api/staff/staff-members
GET/POST/PATCH /api/staff/service-providers
```

### Service provider routes (Bearer token + service_provider role)
```
GET/POST/PATCH/DELETE /api/provider/services
GET /api/provider/bookings
GET /api/provider/calendar
GET /api/provider/earnings
```

### Staff auth
```
POST /api/auth/login
```

### Webhooks (no auth — HMAC verified)
```
POST /api/payments/webhook/paymob
```

### Central admin routes (CentralAdmin token — separate middleware)
```
POST /central/auth/login
GET  /central/auth/me
GET/POST/PATCH/DELETE /central/tenants
POST /central/tenants/{id}/impersonate
POST /central/tenants/{id}/suspend
POST /central/tenants/{id}/restore
GET/PUT /central/tenants/{id}/subscription
GET/POST/PATCH/DELETE /central/tiers
PUT/PATCH /central/tiers/{id}/permissions
GET/POST/PATCH/DELETE /central/service-categories
GET /central/revenue
GET /central/revenue/by-tenant
```

---

## 17. Technology Decisions & Rationale

| Decision | Choice | Reason |
|---|---|---|
| Multi-tenancy package | `stancl/tenancy` v3 | Industry standard for Laravel DB-per-tenant; handles DB switching, tenant events, and central/tenant boundary |
| Role/permission system | `spatie/laravel-permission` | Per-tenant-DB scoping, dynamic role/permission CRUD, Gate integration |
| Auth | Laravel Sanctum | Lightweight token auth, three separate token tables (customer, staff, central admin) |
| Payment gateway | Paymob | Egyptian market standard, supports card, wallet, cash, installment |
| SMS provider | Vonage (primary), Twilio (fallback) | Vonage has better Egypt coverage; abstracted behind `SmsService` interface |
| Queue/cache | Redis | Required for OTP storage (TTL-based), queue workers, permission caching, theme caching |
| QR generation | `SimpleSoftwareIO/QrCode` | Simple, well-maintained Laravel package |
| Frontend | Next.js 14 App Router | Already built, App Router supports server-side tenant config fetch per request |
| Frontend state | Zustand | Already built, lightweight, works with SSR hydration |
| CSS approach | Tailwind + CSS custom properties | Tailwind for utility classes; CSS vars for runtime theme switching per tenant |

---

## 18. Files in This Repository

```
/
├── CONTEXT.md             ← This file — read first
├── CLAUDE.md              ← AI agent instructions (brief)
├── PLAN_BACKEND.md        ← Full backend task list ordered by dependency
├── PLAN_FRONTEND.md       ← Full frontend task list ordered by dependency
├── BACKEND.md             ← Original detailed backend spec (API contracts, DB schema, invariants)
├── PRODUCTION.md          ← Deployment guide
├── CHAT.md                ← Original design conversation log (historical reference)
├── README.md              ← Quick start
├── nextjs-app/            ← Next.js 14 frontend (existing, needs multi-tenant refactor)
├── checkin-pwa/           ← Standalone QR check-in PWA (vanilla HTML/JS)
└── backend-spec/          ← Additional auth flow spec (supplements BACKEND.md)
```

**File reading priority for a new agent:**
1. `CONTEXT.md` (this file) — full picture
2. `PLAN_BACKEND.md` or `PLAN_FRONTEND.md` — task list for current work
3. `BACKEND.md` — detailed API contracts, DB schema, and system invariants when implementing specific features
4. Relevant source files in `nextjs-app/` — current frontend implementation

---

## 19. Current Status

| Layer | Status | Notes |
|---|---|---|
| Next.js frontend | ~85% complete | All pages built, demo mode works, needs multi-tenant refactor (PLAN_FRONTEND.md) |
| Laravel backend | 0% built | Only spec exists (BACKEND.md). Build from scratch following PLAN_BACKEND.md |
| Check-in PWA | Complete | Works standalone, needs to be wired to real tenant backend |
| Multi-tenancy | 0% | Not started. Block 1 of PLAN_BACKEND.md |
| Theme system | 0% backend, 0% frontend refactor | Block 10 backend, Block 1–2 frontend |
| Central admin | 0% | Block 13 backend, Block 11 frontend |
| Service providers | 0% | Block 12 backend, Block 10 frontend |

---

## 20. Non-Negotiable Rules

These rules apply to every implementation decision. Any change that would violate them requires explicit discussion.

1. **`bookings.user_id` is non-nullable.** A booking record can only be created inside a DB transaction that has already confirmed OTP. Never create a booking without a linked user.
2. **`X-Guest-Token` on every response.** The `ResolveGuestSession` middleware must append this header to every response including 4xx and 5xx. Removing it breaks the cart flow.
3. **OTP is verified only once.** The Redis cache entry is deleted before the conversion transaction begins. If the transaction fails, the customer must request a new OTP.
4. **Cart snapshot prices are frozen.** `booking_items.unit_price` comes from the snapshot at cart-add time, never from live package prices.
5. **Draft status is one-directional.** `converted` and `abandoned` are terminal — no code may reverse them.
6. **No staff roles via checkout.** Only the `customer` role is ever assigned during OTP confirmation. Staff roles are assigned only by admins.
7. **Every check-in scan produces an audit log.** This write is synchronous, never queued. A failed audit write must not cause the scan endpoint to error — use try/catch and log to application error log instead.
8. **Paymob webhook always returns HTTP 200.** Non-200 causes Paymob to retry up to 6 times, risking double-processing.
9. **One user per phone number.** `users.phone` has a UNIQUE constraint. Use `firstOrCreate` with race condition handling (catch the unique violation exception).
10. **Never expose raw Eloquent models in API responses.** All responses go through API Resources.
11. **Every mutating endpoint has a FormRequest.** No validation in controllers.
12. **Every data access policy is enforced via a Policy class.** No manual `tenant_id` checks in controllers — Policies handle ownership verification.
13. **Tenant data never crosses to another tenant.** The stancl/tenancy DB switch ensures this at the infrastructure level, but all Policies must also enforce it explicitly.
14. **Central models use `CentralConnection` trait.** Any model stored in the central DB must use this trait to ensure it queries the central DB regardless of whether tenancy is currently initialized.
