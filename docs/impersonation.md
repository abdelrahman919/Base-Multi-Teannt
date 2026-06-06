# Impersonation Feature

Impersonation allows privileged users to act as another user for support and troubleshooting purposes, without knowing their password. Every session is time-limited, fully audited, and subject to strict security invariants.

---

## Who Can Impersonate Whom

| Initiator | Target | Path |
|---|---|---|
| Central admin (`is_super_admin = true`) | Any `Tenant\User` on any tenant | Cross-DB |
| Tenant admin (`tenant_admin` role) | Any `Tenant\User` within their own tenant | Same-DB |

Customers (`Tenant\Customer`) cannot be impersonated and cannot initiate impersonation.

---

## How It Works

### Starting a Session

**Central admin → tenant staff user**

```
POST /central/tenants/{tenantId}/users/{userId}/impersonate
Authorization: Bearer <central-admin-token>
```

**Tenant admin → another staff user**

```
POST /staff/users/{userId}/impersonate
Authorization: Bearer <staff-session-token>   (must hold tenant_admin role)
```

Both endpoints return:

```json
{
  "success": true,
  "message": "Impersonation started.",
  "data": {
    "token": "5|plainTextImpersonationToken",
    "session_id": 12,
    "expires_in": 7200
  }
}
```

The returned token is a normal Sanctum `auth:staff` token with name `staff-impersonation`. The client uses it exactly like a regular staff token — same subdomain, same `Authorization: Bearer` header — but it expires in **2 hours** and cannot be renewed.

---

### Acting as the Impersonated User

The impersonation token is a valid `auth:staff` token. All staff endpoints work normally. The impersonated user's Spatie roles and permissions govern what the token can access — the impersonator does not inherit any elevated privileges beyond what the target user has.

**Exception:** if the target user holds the `super_tenant` role, the Gate bypass for that role is **suppressed** during impersonation. The `super_tenant` bypass only applies to users holding their own normal `staff-session` token, never to an impersonation token.

---

### Identifying an Impersonation Session

`GET /auth/me` with an impersonation token returns an additional `impersonating` field:

```json
{
  "success": true,
  "message": "User fetched successfully.",
  "data": {
    "id": 7,
    "name": "Ahmed Hassan",
    "email": "user@tenant.com",
    "roles": ["tenant_admin"],
    "permissions": ["..."],
    "impersonating": {
      "id": 1,
      "name": "Platform Support",
      "type": "central_admin"
    }
  }
}
```

For a normal `staff-session` token, `impersonating` is always `false`.

The `type` field is either `"central_admin"` or `"tenant_user"`.

---

### Ending a Session

The bearer of an impersonation token can end the session explicitly:

```
POST /staff/impersonation/stop
Authorization: Bearer <staff-impersonation-token>
```

```json
{
  "success": true,
  "message": "Impersonation ended.",
  "data": null
}
```

After this call the token is immediately revoked. The `impersonation_sessions` audit record is closed with `end_reason = "manually_ended"`.

If the token is simply left to expire (not explicitly stopped), it becomes invalid after 2 hours via Sanctum's built-in expiry check. A scheduled cleanup command marks those sessions as `end_reason = "token_expired"`.

---

## Audit Log

Every impersonation session is recorded in the `impersonation_sessions` table on the **central DB**. The record is written synchronously — if the audit write fails, the token is deleted and the request returns a 500. No impersonation token can exist without a corresponding audit record.

Key fields:

| Field | Description |
|---|---|
| `impersonator_id` + `impersonator_type` | Who initiated the session |
| `tenant_id` | Which tenant's DB the target lives in |
| `impersonated_user_id` | Target user's ID in that tenant's DB |
| `impersonated_user_name/email` | Denormalized — readable even after tenant deletion |
| `token_id` | The Sanctum token ID in the tenant's `personal_access_tokens` |
| `started_at` | When the session began |
| `ended_at` | When the session ended (null if still active or not yet cleaned up) |
| `end_reason` | `manually_ended`, `token_expired`, or `unknown` |

The audit table lives on the central DB so platform owners can query all active sessions across all tenants without touching individual tenant databases.

---

## Security Invariants

| Rule | Enforcement |
|---|---|
| Cannot impersonate a `super_tenant` user | `ImpersonationService::assertImpersonationAllowed()` → 403 |
| Cannot impersonate yourself (tenant path) | Same method → 422 |
| Cannot start a session while holding an impersonation token | Checked at start of `impersonateAsTenantAdmin()` → 422 |
| Cannot target a user who is already being impersonated | Open session check against `impersonation_sessions` → 422 |
| `super_tenant` Gate bypass does not apply to impersonation tokens | `AppServiceProvider::Gate::before()` checks `token->name !== 'staff-impersonation'` |
| Tenant admin cannot impersonate across tenants | Tenancy DB scope — target query runs only on the active tenant's DB |
| Tokens expire after 2 hours regardless | Sanctum `expires_at` column; auto-rejected by `auth:staff` guard |
| No orphaned tokens without audit records | Compensating delete in service if audit write fails |

---

## Token Naming Convention

| Token name | Source | Purpose |
|---|---|---|
| `staff-session` | `StaffAuthService::login()` | Normal staff authentication |
| `central-session` | `CentralAuthService::login()` | Central admin authentication |
| `staff-impersonation` | `ImpersonationService` | Impersonation sessions only |

The token name is the single discriminator used by `StaffUserResource` and the Gate bypass to detect impersonation context. It is defined as `ImpersonationService::TOKEN_NAME` — never duplicated as a string literal.

---

## Relevant Files

| File | Role |
|---|---|
| `app/Services/Impersonation/ImpersonationService.php` | All business logic |
| `app/Http/Controllers/Central/ImpersonationController.php` | Central admin endpoint |
| `app/Http/Controllers/Tenant/ImpersonationController.php` | Tenant admin + stop endpoints |
| `app/Http/Resources/Tenant/StaffUserResource.php` | Dynamic `impersonating` field |
| `app/Providers/AppServiceProvider.php` | Gate bypass suppression |
| `database/migrations/2026_03_29_000001_create_impersonation_sessions_table.php` | Audit table |
| `routes/api.php` | Central route |
| `routes/tenant.php` | Tenant routes |
