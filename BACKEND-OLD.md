# Qasr El Nile — Backend Implementation Guide

**Stack:** Laravel 10 + Sanctum + Redis + Paymob + Vonage/Twilio SMS
**Status:** Not yet built — frontend complete with demo mode, this document is the build spec

---

## 1. Database Schema

### 1.1 Tables

**`users`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK | |
| name | string | Defaults to `'Guest'` for OTP-created users |
| email | string unique | Placeholder format: `guest_PHONE@placeholder.invalid` |
| phone | string unique | E.164 format: `+20XXXXXXXXXX` |
| password | string | Random 32-char hash for customers (never disclosed) |
| role | enum | `customer`, `checkin_staff`, `tenant_admin`, `super_admin` |
| tenant_id | bigint nullable FK | Null for customers, set for staff |
| phone_verified_at | timestamp nullable | Set on first OTP confirmation |
| created_at / updated_at | timestamps | |

**`tenants`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK | |
| name | string | Hall/venue/service provider name |
| commission_rate | decimal(5,2) | Platform fee percentage |
| is_active | boolean | |

**`venues`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK | |
| tenant_id | bigint FK | |
| name | string | |
| slug | string unique | |
| description | text nullable | |
| city | string | |
| address | string | |
| capacity_min | int | |
| capacity_max | int | |
| base_price | decimal(10,2) | |
| amenities | JSON | Array of strings |
| style_tags | JSON | Array of strings |
| average_rating | decimal(2,1) | |
| review_count | int | |
| is_active | boolean | |
| cover_image | string nullable | |
| gallery | JSON nullable | Array of image URLs |

**`venue_packages`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK | |
| venue_id | bigint FK | |
| name | string | |
| price | decimal(10,2) | |
| min_guests | int | |
| max_guests | int | |
| inclusions | JSON | Array of strings |
| is_active | boolean | |

**`services`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK | |
| tenant_id | bigint FK | |
| category | string | photography, makeup, dress, decoration, transport, catering, hair, card |
| name | string | |
| slug | string unique | |
| description | text nullable | |
| city | string nullable | |
| base_price | decimal(10,2) | |
| average_rating | decimal(2,1) | |
| review_count | int | |
| is_upsell | boolean | Shown as add-on during booking |
| cover_image | string nullable | |

**`service_categories`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK | |
| name | string | |
| slug | string unique | |
| icon | string nullable | Emoji or icon identifier |

**`guest_sessions`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK | |
| token | string(38) unique | Format: `guest_` + 32 hex chars |
| user_id | bigint nullable FK | Set on OTP confirmation |
| cart | JSON nullable | Server-side cart (source of truth) |
| ip_address | string nullable | |
| user_agent | string nullable | |
| expires_at | timestamp | Fixed at creation + 30 days |
| last_active_at | timestamp | Updated on every request |
| created_at / updated_at | timestamps | |

**`guest_bookings`** (drafts)
| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK | |
| guest_session_id | bigint FK | |
| venue_id | bigint FK | |
| tenant_id | bigint FK | |
| event_date | date | |
| guest_count | int | |
| items | JSON | Cart snapshot at draft time |
| total_amount | decimal(10,2) | |
| notes | text nullable | |
| contact_name | string nullable | Set during OTP request |
| contact_phone | string nullable | Normalized E.164 |
| contact_email | string nullable | |
| status | enum | `draft`, `pending_auth`, `converted`, `abandoned` |
| user_id | bigint nullable FK | Set on conversion |
| booking_id | bigint nullable FK | Set on conversion |
| otp_requests_count | int default 0 | Max 3 per draft |
| created_at / updated_at | timestamps | |

**`bookings`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK | |
| reference | string unique | Format: `QN-YYYY-XXXXXX` |
| user_id | bigint FK (non-nullable) | |
| venue_id | bigint FK | |
| tenant_id | bigint FK | |
| guest_session_id | bigint FK | Write-once, never updated |
| event_date | date | |
| guest_count | int | |
| subtotal | decimal(10,2) | |
| platform_fee | decimal(10,2) | |
| total_amount | decimal(10,2) | |
| status | enum | `pending`, `pending_payment`, `confirmed`, `cancelled`, `completed`, `refunded` |
| payment_status | enum | `unpaid`, `paid`, `refunded` |
| notes | text nullable | |
| qr_token | string nullable | For check-in scanning |
| qr_image_path | string nullable | Storage path to generated QR |
| checked_in_at | timestamp nullable | |
| created_at / updated_at | timestamps | |

**`booking_items`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK | |
| booking_id | bigint FK | |
| bookable_type | string | `venue_package` or `service_package` |
| bookable_id | bigint | |
| label | string | |
| unit_price | decimal(10,2) | From cart snapshot, NOT live price |
| quantity | int | |
| snapshot | JSON | Immutable after confirmation |

**`availability_blocks`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK | |
| venue_id | bigint FK | |
| blocked_date | date | |
| reason | string nullable | `booked`, `maintenance`, `manual` |
| booking_id | bigint nullable FK | |

**`payments`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK | |
| booking_id | bigint FK | |
| gateway | string | `paymob` |
| method | string | `card`, `wallet`, `cash`, `install` |
| amount | decimal(10,2) | |
| currency | string default `EGP` | |
| status | enum | `pending`, `succeeded`, `failed`, `refunded` |
| gateway_order_id | string nullable | Paymob order ID |
| gateway_response | JSON nullable | Raw gateway response |
| created_at / updated_at | timestamps | |

**`payment_webhook_logs`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK | |
| gateway | string | |
| payload | JSON | Raw webhook body |
| hmac_valid | boolean | |
| processed | boolean | |
| error | text nullable | |
| created_at | timestamp | |

**`checkin_audit_logs`**
| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK | |
| user_id | bigint FK | Staff member who scanned |
| tenant_id | bigint FK | |
| qr_token | string(64) | Truncated |
| booking_id | bigint nullable | Null if token not found |
| booking_reference | string nullable | |
| outcome | enum | `success`, `already_checked_in`, `not_found`, `wrong_venue`, `cancelled`, `not_confirmed` |
| is_override | boolean default false | |
| override_reason | string nullable | |
| ip_address | string | |
| user_agent | string | |
| http_status | int | |
| duration_ms | int | |
| scanned_at | timestamp | |

---

## 2. API Routes

### 2.1 Guest Routes (no auth — X-Guest-Token only)

All routes go through `ResolveGuestSession` middleware.

```
GET    /api/venues                          → VenueController@index
GET    /api/venues/{id}                     → VenueController@show
GET    /api/venues/{id}/availability        → VenueAvailabilityController@show
GET    /api/services                        → ServiceController@index
GET    /api/service-categories              → ServiceCategoryController@index
GET    /api/guest/cart                      → GuestCartController@show
POST   /api/guest/cart/add                  → GuestCartController@add
DELETE /api/guest/cart/{key}                → GuestCartController@remove
DELETE /api/guest/cart                      → GuestCartController@clear
POST   /api/guest/booking-draft             → BookingDraftController@store
PATCH  /api/guest/booking-draft/{id}        → BookingDraftController@update
POST   /api/guest/checkout/request-otp      → OtpController@request
POST   /api/guest/checkout/confirm-otp      → OtpController@confirm
```

### 2.2 Authenticated Customer Routes (Bearer token)

```
GET    /api/bookings                        → BookingController@index
GET    /api/bookings/{id}                   → BookingController@show
POST   /api/bookings/{id}/cancel            → BookingController@cancel
POST   /api/payments/initiate               → PaymentController@initiate
GET    /api/payments/{id}/status            → PaymentController@status
GET    /api/auth/me                         → AuthController@me
POST   /api/auth/logout                     → AuthController@logout
```

### 2.3 Staff Routes (Bearer token + role check)

Middleware: `auth:sanctum` + `role:checkin_staff,tenant_admin,super_admin`

```
GET    /api/staff/dashboard                 → DashboardController@index
GET    /api/staff/dashboard/upcoming        → DashboardController@upcoming
GET    /api/staff/bookings                  → StaffBookingController@index
GET    /api/staff/bookings/{id}             → StaffBookingController@show
PATCH  /api/staff/bookings/{id}             → StaffBookingController@update
POST   /api/staff/bookings/{id}/override-status → StaffBookingController@overrideStatus
POST   /api/staff/bookings/{id}/qr          → StaffBookingController@regenerateQr
POST   /api/staff/checkin                   → CheckinController@scan
GET    /api/staff/checkin/log               → CheckinController@log
GET    /api/staff/venues                    → StaffVenueController@index
PATCH  /api/staff/venues/{id}               → StaffVenueController@update
POST   /api/staff/venues/{id}/block-date    → StaffVenueController@blockDate
DELETE /api/staff/venues/{id}/block-date/{date} → StaffVenueController@unblockDate
GET    /api/staff/reports/revenue            → ReportController@revenue
POST   /api/staff/reports/export             → ReportController@export
```

### 2.4 Webhooks (no auth — HMAC verified)

```
POST   /api/payments/webhook/paymob         → PaymobWebhookController@handle
```

### 2.5 Staff Auth

```
POST   /api/auth/login                      → AuthController@login
```

---

## 3. Middleware

### 3.1 `ResolveGuestSession` (Global on API group)

Runs on every API request. Behavior:

1. Read `X-Guest-Token` from request header
2. If valid and not expired → use session, touch `last_active_at`
3. If missing/expired/malformed → create new session
4. If request is authenticated and `session.user_id` is null → link user
5. Bind session to service container: `app()->instance(GuestSession::class, $session)`
6. After response: set `X-Guest-Token` header on **every** response (including 4xx/5xx)

Token format: `guest_` + `bin2hex(random_bytes(16))` = 38 characters total.
Session expires 30 days after creation (fixed, not extended on activity).

### 3.2 CORS Configuration

`config/cors.php`:
```php
'allowed_headers' => ['*'],
'exposed_headers' => ['X-Guest-Token'],
```

---

## 4. Authentication

### 4.1 Customer Auth — Phone OTP

**No password required.** Customers authenticate only via phone OTP during checkout.

**`POST /guest/checkout/request-otp`**
- Required: `draft_id`, `phone`; Optional: `name`, `email`
- Validates draft belongs to current guest session
- Draft status must be `draft` or `pending_auth`
- Phone validation: `^(\+20|0)?1[0125]\d{8}$` (Egyptian mobile), normalized to E.164
- Rate limit: max 3 OTP requests per draft (4th → 429, draft → `abandoned`)
- Generates 6-digit OTP: `str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT)`
- Stores in Redis: `Cache::put('otp:' . phone, ['otp' => Hash::make($code), 'attempts' => 0], 600)`
- Dispatches SMS job to `notifications` queue
- Updates draft: `status = 'pending_auth'`, sets contact fields
- **Never returns OTP in response**

**`POST /guest/checkout/confirm-otp`**
- Required: `draft_id`, `otp`
- Draft must be in `pending_auth` status
- OTP verification:
  1. Cache lookup `otp:{normalizedPhone}`
  2. Cache miss → 422 "OTP expired"
  3. Increment attempts counter **before** hash check
  4. `attempts > 5` → delete cache, 422 "Too many attempts"
  5. Hash mismatch → 422 with remaining attempts
  6. Hash match → delete cache, proceed

**On successful OTP — single DB transaction:**
1. Create or link user (see section 4.3)
2. Verify venue+date availability (SELECT FOR UPDATE)
3. Create `bookings` record from draft
4. Create `booking_items` from draft items
5. Set `guest_bookings.status = 'converted'`
6. Set `guest_sessions.user_id`, clear cart
7. Set `users.phone_verified_at`

**After transaction commits:**
1. Assign `customer` role if missing
2. Issue Sanctum token: `$user->createToken('customer')->plainTextToken`
3. Return `{ token, user, booking }`

### 4.2 Staff Auth — Email + Password

**`POST /auth/login`**
- Email + password → Sanctum personal access token
- Response includes user role for client-side routing
- Frontend rejects `customer` role tokens at the staff login page

### 4.3 User Linking Logic (Returning Customers)

```
Phone exists in users table?
├── YES → Use existing user (do NOT create new)
│         Update name/email if draft has better data
│         Replace placeholder emails only
└── NO  → Create new user:
          name = draft.contact_name ?? 'Guest'
          email = draft.contact_email ?? 'guest_PHONE@placeholder.invalid'
          phone = normalized E.164
          password = Hash::make(Str::random(32))
          role = 'customer'
```

Placeholder email pattern: `/^guest_\d+@placeholder\.invalid$/`
Never expose placeholder emails in API responses — return `null` instead.

**`users.phone` has a UNIQUE database constraint.** Use `firstOrCreate` with catch for race conditions.

### 4.4 Phone Normalization

```
1. Strip all non-digit characters
2. Starts with '002' → replace with '+'
3. Starts with '20', length 12 → prepend '+'
4. Starts with '0', length 11 → replace '0' with '+20'
5. Starts with '1', length 10 → prepend '+20'
6. Validate: /^\+20[0-9]{10}$/
```

### 4.5 Auth Separation Rules

| Property | Customer | Staff |
|----------|----------|-------|
| Login mechanism | Phone OTP only | Email + password only |
| Token endpoint | `confirm-otp` | `/auth/login` |
| Roles | `customer` only | `checkin_staff`, `tenant_admin`, `super_admin` |
| Can access staff routes | Never | Yes |
| Can initiate payments | Yes (own bookings) | No |
| Password required | No | Yes |

A user may **not** hold both `customer` and a staff role simultaneously.

---

## 5. Guest Session & Cart

### 5.1 Cart Storage

Cart is stored server-side in `guest_sessions.cart` as JSON. **Server is source of truth**, not client localStorage.

Cart item shape:
```json
{
  "key": "venue_package_42",
  "bookable_type": "venue_package",
  "bookable_id": 42,
  "label": "القاعة الذهبية — الباقة الذهبية",
  "venue_id": 7,
  "tenant_id": 3,
  "price": 32000.00,
  "quantity": 1,
  "snapshot": {
    "package_name": "الباقة الذهبية",
    "venue_name": "القاعة الذهبية",
    "inclusions": ["إيجار ٨ ساعات", "إضاءة احترافية"],
    "min_guests": 200,
    "max_guests": 400
  }
}
```

The `snapshot` is frozen at add-to-cart time. Price changes to packages do **not** affect existing cart items.

### 5.2 Session Lifecycle

- **Creation**: Auto on first API request without valid token
- **Expiry**: 30 days from creation (fixed, not extended)
- **Linking**: `user_id` set on OTP confirmation
- **Pruning**: Weekly scheduled command deletes expired sessions with no user and no converted drafts

```php
GuestSession::where('expires_at', '<', now())
    ->whereNull('user_id')
    ->whereDoesntHave('guestBookings', fn ($q) => $q->where('status', 'converted'))
    ->delete();
```

### 5.3 Booking Draft

`POST /guest/booking-draft` creates a draft from current cart state. The draft captures:
- venue_id, tenant_id, event_date, guest_count
- Items snapshot from cart
- Calculated total_amount

Draft status transitions (one-directional only):
```
draft → pending_auth
draft → abandoned
pending_auth → converted
pending_auth → abandoned
```
`converted` and `abandoned` are **terminal** — no reversal allowed.

---

## 6. Payment — Paymob Integration

### 6.1 Setup

Required config (`config/paymob.php`):
```php
return [
    'api_key'        => env('PAYMOB_API_KEY'),
    'integration_id' => env('PAYMOB_INTEGRATION_ID'),
    'iframe_id'      => env('PAYMOB_IFRAME_ID'),
    'webhook_secret' => env('PAYMOB_WEBHOOK_SECRET'),
    'hmac_secret'    => env('PAYMOB_HMAC_SECRET'),
];
```

### 6.2 Payment Flow

1. **Initiate**: `POST /payments/initiate` — creates Paymob order, returns iframe/redirect URL
2. **Customer pays**: via Paymob hosted page or inline iframe
3. **Webhook**: `POST /payments/webhook/paymob` — HMAC-SHA512 verified, updates booking status
4. **Frontend polling**: `GET /payments/{id}/status` every 3s (up to 10 attempts)

### 6.3 Webhook Handler Rules

- **MUST always return HTTP 200** (non-200 causes Paymob to retry up to 6x → double-processing risk)
- Verify HMAC-SHA512 signature
- Log every webhook to `payment_webhook_logs`
- Handle idempotency: if payment already `succeeded`, log as duplicate and return silently
- Handle early webhooks: if booking is still `pending` (not yet `pending_payment`), update both status and payment_status in one transaction
- Outer try/catch must never be removed

### 6.4 Return URLs

Configure in Paymob dashboard:
```
Success: https://yourdomain.com/payment?booking_id={order.merchant_order_id}&status=success
Failure: https://yourdomain.com/payment?booking_id={order.merchant_order_id}&status=failed
```

### 6.5 Stale Payment Handling

Scheduled command `payments:check-stale`:
- Finds payments in `pending` status older than 2 hours
- Flags for manual review (no auto-cancellation)
- After 24 hours, customer may retry with `POST /payments/initiate` (creates new payment row, old one preserved)

---

## 7. QR Check-in System

### 7.1 QR Generation

- Generated on booking confirmation using `SimpleSoftwareIO/QrCode`
- Contains `qr_token` (unique per booking)
- Dispatched via `qr-delivery` queue
- Stored at `qr_image_path` (use `php artisan storage:link`)

### 7.2 Check-in Scan (`POST /staff/checkin`)

- Staff scans QR → sends `qr_token`
- Validates: token exists, booking confirmed, correct venue, not already checked in
- Sets `bookings.checked_in_at`

### 7.3 Audit Logging (INVARIANT)

**Every scan attempt** must produce a `checkin_audit_logs` row **synchronously** (not queued), regardless of outcome.

Required fields on every entry:
- `user_id` (staff), `tenant_id`, `qr_token`, `booking_id` (null if not found)
- `outcome`: `success`, `already_checked_in`, `not_found`, `wrong_venue`, `cancelled`, `not_confirmed`
- `ip_address`, `user_agent`, `http_status`, `duration_ms`, `scanned_at`

A failed audit write must **not** cause the scan endpoint to error — use try/catch and log to application error log.

---

## 8. Staff Admin Features

### 8.1 Dashboard (`GET /staff/dashboard`)

Return 8 KPIs: total bookings, confirmed today, revenue this month, pending payments, upcoming events, check-ins today, average rating, active venues.

### 8.2 Booking Management

- List with search, filter (status, date range, venue), pagination
- Update booking details
- Override status (with reason logged)
- Regenerate QR code

### 8.3 Venue Management

- List venues for tenant
- Update venue details
- Block/unblock dates on calendar
- Toggle venue active status

### 8.4 Reports

- Revenue by period (daily/weekly/monthly)
- Per-venue breakdown
- CSV/Excel export via `POST /staff/reports/export`

---

## 9. Queue Workers & Scheduled Commands

### 9.1 Queues

Three named queues:
```bash
php artisan queue:work --queue=notifications,qr-delivery,admin-alerts
```

| Queue | Jobs |
|-------|------|
| `notifications` | OTP SMS dispatch |
| `qr-delivery` | QR code generation after booking confirmation |
| `admin-alerts` | Staff notifications for new bookings |

Production: run via Supervisor with `numprocs=2`, `autorestart=true`.

### 9.2 Scheduled Commands

| Command | Schedule | Purpose |
|---------|----------|---------|
| `guest:prune-sessions` | Weekly | Delete expired anonymous sessions |
| `payments:check-stale` | Every 2 hours | Flag stuck pending payments |
| `schedule:run` | Every minute (cron) | Laravel scheduler entry point |

---

## 10. SMS Provider Configuration

### 10.1 Vonage (recommended for Egypt)

```env
SMS_PROVIDER=vonage
VONAGE_KEY=your_api_key
VONAGE_SECRET=your_api_secret
VONAGE_FROM=QasrElNile
```

### 10.2 OTP Security Rules

- 6-digit numeric code
- 10-minute TTL (Redis, absolute — not reset on wrong guesses)
- Max 5 verification attempts per OTP
- Max 3 OTP requests per draft (4th → draft abandoned)
- Rate limit: max 3 OTP requests per phone per hour
- OTP stored as bcrypt hash in Redis — never in plain text
- **Never return OTP in any API response**

---

## 11. System Invariants

These rules must never be violated. Any code change that would cause a violation requires lead engineer review.

1. **`bookings` requires authenticated user** — `bookings.user_id` is non-nullable. Only created inside `convertDraft()` after OTP verification.

2. **`X-Guest-Token` on every response** — including 4xx and 5xx. Removing the middleware breaks the guest cart flow.

3. **OTP verified only once** — cache entry deleted on first success, before transaction begins. If transaction fails, customer must request new OTP.

4. **Cart snapshot price used for booking** — `booking_items.unit_price` comes from cart snapshot, never from live `VenuePackage` price.

5. **Draft status transitions are one-directional** — `converted` and `abandoned` are terminal. No reversal.

6. **No staff roles via checkout flow** — only `customer` role assigned during OTP. Staff roles assigned only by admins.

7. **Every check-in scan produces audit log** — synchronous write, never queued. Failed audit write must not error the scan endpoint.

8. **Webhook always returns 200** — non-200 causes Paymob retries and double-processing risk.

9. **One user per phone number** — `users.phone` UNIQUE constraint. Use `firstOrCreate` with race condition handling.

10. **`bookings.guest_session_id` is write-once** — set at creation, never updated. Audit trail integrity.

11. **Availability + booking creation are atomic** — both in same `DB::transaction()` with `SELECT FOR UPDATE`.

12. **`booking_items.snapshot` immutable after confirmation** — evidentiary record of what customer was promised.

---

## 12. Required Laravel Packages

```bash
composer require laravel/sanctum
composer require vonage/client-core          # or twilio/sdk
composer require simplesoftwareio/simple-qrcode
composer require sentry/sentry-laravel
```

---

## 13. Environment Variables

### Laravel `.env`

```env
APP_ENV=production
APP_DEBUG=false

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_DATABASE=qasr_el_nile

SESSION_DRIVER=redis
CACHE_DRIVER=redis
QUEUE_CONNECTION=redis

SANCTUM_STATEFUL_DOMAINS=yourdomain.com
SANCTUM_EXPIRATION=43200  # 30 days in minutes

SMS_PROVIDER=vonage
VONAGE_KEY=
VONAGE_SECRET=
VONAGE_FROM=QasrElNile

PAYMOB_API_KEY=
PAYMOB_INTEGRATION_ID=
PAYMOB_IFRAME_ID=
PAYMOB_WEBHOOK_SECRET=
PAYMOB_HMAC_SECRET=
```

### Frontend `.env.local` (for production)

```env
NEXT_PUBLIC_DEMO_MODE=false
NEXT_PUBLIC_API_URL=https://api.qasrelnile.com/api
NEXT_PUBLIC_APP_URL=https://qasrelnile.com
NEXT_PUBLIC_PAYMOB_IFRAME_ID=your_id
PAYMOB_WEBHOOK_SECRET=your_secret
```

---

## 14. Implementation Order

| Step | What | Depends On |
|------|------|-----------|
| 1 | Laravel install + Sanctum + Redis config | — |
| 2 | Migrations (all tables above) | Step 1 |
| 3 | Models + relationships + factories | Step 2 |
| 4 | `ResolveGuestSession` middleware + CORS | Step 3 |
| 5 | Venue & service controllers (public read) | Step 4 |
| 6 | Guest cart controller | Step 4 |
| 7 | Booking draft controller | Step 6 |
| 8 | OTP request + confirm (with user linking) | Step 7 |
| 9 | Booking creation (inside OTP confirm transaction) | Step 8 |
| 10 | Payment initiation + Paymob webhook | Step 9 |
| 11 | QR generation (queue job) | Step 9 |
| 12 | Check-in scan + audit logging | Step 11 |
| 13 | Staff auth (login endpoint) | Step 3 |
| 14 | Staff dashboard + booking management | Step 13 |
| 15 | Staff venue management + reports | Step 14 |
| 16 | Scheduled commands (prune sessions, stale payments) | Step 10 |
| 17 | SMS provider integration (Vonage/Twilio) | Step 8 |
| 18 | Sentry + error tracking | Any time |

---

## 15. Frontend ↔ Backend Contract

The frontend API layer (`nextjs-app/services/api/*.ts`) already has all endpoint calls implemented with demo-mode fallbacks. When the backend is ready:

1. Set `NEXT_PUBLIC_DEMO_MODE=false`
2. Set `NEXT_PUBLIC_API_URL` to backend URL
3. All API calls route to real endpoints automatically
4. Token interceptors (`lib/api.ts`) handle `X-Guest-Token` and `Bearer` headers
5. The `isDemoMode()` checks in service files bypass to mock data when true

No frontend code changes required — the dual-path architecture handles the switch.
