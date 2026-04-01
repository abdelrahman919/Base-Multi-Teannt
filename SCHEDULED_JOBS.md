# Scheduled Jobs & Cron Registry

**This file is the single source of truth for all scheduled Artisan commands and background queue workers in this project.**

Every time a new scheduled command or queue job is added, update this file. Include: command/job name, schedule, queue (if applicable), purpose, and which block introduced it.

---

## Scheduled Artisan Commands

| Command | Schedule | Introduced | Purpose |
|---|---|---|---|
| `guest:prune-sessions` | Weekly (Sunday midnight) | Block 5 | Delete expired anonymous guest sessions with no converted bookings |
| `payments:check-stale` | Every 2 hours | Block 9 | Flag `pending` payments older than 2 hours for manual review |
| `tenants:check-subscription-expiry` | Daily (midnight) | Block 13 | Flag past-due tenant subscriptions |
| `domains:verify-pending` | Daily (2am) | Block 15 | Check unverified custom domain DNS records and mark verified |
| `impersonation:cleanup-expired` | Hourly | Block 4 (impersonation) | Find `impersonation_sessions` rows where `ended_at IS NULL AND started_at < now() - 2h`, set `end_reason = token_expired` |

---

## Queue Workers & Named Queues

| Queue Name | Supervisor Workers | Purpose |
|---|---|---|
| `notifications` | 2 | OTP SMS dispatch, booking confirmation SMS, admin alerts |
| `qr-delivery` | 1 | QR code generation after booking confirmation |
| `admin-alerts` | 1 | New booking alerts to tenant admin |

---

## Queued Jobs

| Job Class | Queue | Introduced | Purpose |
|---|---|---|---|
| `SendOtpSmsJob` | `notifications` | Block 7 | Dispatch OTP SMS via SmsService (Vonage/Twilio) |
| `SendBookingConfirmationSmsJob` | `notifications` | Block 14 | Send booking confirmation SMS after conversion; uses tenant custom template if tier permits |
| `SendAdminNewBookingAlertJob` | `admin-alerts` | Block 14 | Notify tenant_admin of a new booking |
| `GenerateQrCodeJob` | `qr-delivery` | Block 8 | Generate QR image after booking confirmation, store to tenant storage |
| `RegenerateQrJob` | `qr-delivery` | Block 8 | Invalidate old QR token and generate a new one on staff request |

---

## Notes

- All jobs carry `tenant_id` in their payload and call `tenancy()->initialize()` on pickup so they always run in the correct tenant DB context.
- The `notifications` queue has 2 workers because OTP SMS must be delivered fast (customer is waiting at checkout).
- Scheduled commands that touch tenant data loop over all active tenants and initialize tenancy per iteration.
- Add new entries here **before** merging any PR that introduces a new job or scheduled command.
