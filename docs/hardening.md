# Week 8 — Hardening (NFR-02, NFR-04)

## Security pass: OWASP Top 10 (2021)

| # | Risk | How Amanah handles it | Where |
|---|---|---|---|
| A01 | Broken access control | Every tenant table has `tenant_id` + a global scope that **fails closed** (no charity bound → exception). Policies per action; members of one charity get 404/403 on another. Super Admin panel answers 404 to everyone else. Signed URLs for invitations, receipts, stop links, exports. | `BelongsToTenant`, `TenantPolicy`, `EnsureTenantMember`, `EnsureSuperAdmin`; `IsolationTest`, `EveryTenantTableIsScopedTest` |
| A02 | Cryptographic failures | No card data ever reaches Amanah (Stripe-hosted Checkout + Customer Portal; only Stripe ids and the card's last 4 digits from Cashier). Passwords bcrypt-hashed. HTTPS-only session cookie in production; HSTS on HTTPS in production. Receipts/exports on the private disk, served only through signed or authorized routes. | `config/session.php`, `SecurityHeaders` |
| A03 | Injection | Eloquent/query builder bindings everywhere; `LIKE` searches escape `%`/`_`. Blade escapes output (no `{!! !!}` in views). CSV exports guard against formula injection (`safeCell()`). | `ExportDonations::safeCell()` |
| A04 | Insecure design | Money as integer minor units; amounts read back **from Stripe**, never from the browser; webhooks idempotent (unique Stripe event id, unique references). Read-only mode blocks every Livewire write automatically. | `RecordDonation`, `webhook_events`, `ReadOnlyGuard` |
| A05 | Security misconfiguration | Security headers on every response (`nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`, HSTS). Production must run with `APP_DEBUG=false` (deploy checklist). Translated error pages without stack traces. | `SecurityHeaders` |
| A06 | Vulnerable components | `composer audit` runs in CI on every PR; `npm audit` was clean at the time of this pass. | `.github/workflows/ci.yml` |
| A07 | Identification & authentication failures | Login: 5 failures per email + IP per minute **and** 20 failures per IP per 10 minutes. Registration: 5 charities per IP per hour. Email verification required. Session regenerated on login. In production, passwords found in known breaches are refused (Have I Been Pwned, k-anonymity). | `Login`, `Register`, `AppServiceProvider` |
| A08 | Software & data integrity | Stripe webhook signatures checked; Connect webhooks re-read the object from Stripe instead of trusting the event body. CI must be green before merging to the protected `main`. | `StripeWebhookController`, `StripeConnectWebhookController` |
| A09 | Logging & monitoring failures | Activity log per charity (FR-23), admin action log, `Log::notice` for admin actions, System health page (failed jobs, stuck webhooks, scheduler). Sentry/uptime monitoring: Week 8 part 2. | `ActivityLog`, `AdminAction`, `SystemHealth` |
| A10 | Server-side request forgery | The server only calls Stripe (fixed host, SDK) and Have I Been Pwned; no user-supplied URL is ever fetched. Social links are checked against a host allow-list and only rendered, never fetched. | `SiteContent` |

**CSRF:** every form and Livewire request carries Laravel's CSRF token (`web` middleware). Only the two Stripe
webhook routes are outside the session/CSRF group, and both check Stripe's signature.

**Rate limits (named limiters, separate counters):** `donation-start`, `donation-thanks`, `donor-links`,
`invitation-links`, `email-verification`, `admin-export`, plus the login and registration limits above.

**Not done yet (and why):** no Content-Security-Policy — Livewire and Alpine need inline scripts and `eval`;
a CSP with nonces is a later step. Two-factor login for Owners is on the "Later" list.

## Performance (NFR-02)

### Test data

`sail artisan loadtest:seed` creates 20 charities (`load-01` … `load-20`) with 8 campaigns, 6,250 donors and
25,000 donations each — **500,000 donations** — plus the stored totals and daily summaries.
`sail artisan loadtest:seed --clean` removes it all. Both refuse to run in production.

### What the 500k rows showed

| Query | Before | After | Fix |
|---|---|---|---|
| Admin "Latest donations" (all charities, newest first) | 890 ms, full table scan + sort | 4 ms | index `donations.paid_at` |
| Dashboard "new donors this month" | scan of the charity's donors | 0.9 ms | index `donors (tenant_id, first_donated_at)` |
| Membership check on a dashboard page | 20 identical queries | 1 | `User::isMemberOf()` remembers the answer for the request |
| Queries per page: dashboard / donors list | 46 / 18 | 27 / 9 | (membership check) |

The charity's own lists were already fine: latest donations, donors list and donor totals all use their indexes
(2–5 ms each at 25,000 donations per charity).

### Measured response times (local)

Laptop: 2 CPUs, WSL capped at 3 GB, Sail's development server (**one PHP worker**), config/routes/views cached.
30 sequential requests per page against `load-01` (25,000 donations), measured with curl:

| Page | Median | p95 |
|---|---|---|
| Donation page `/donate/{campaign}` | 76 ms | 155 ms |
| Donors list `/donors` | 130 ms | 208 ms |
| Dashboard `/dashboard` | 181 ms | 239 ms |

p95 < 300 ms per request holds locally.

**k6 locally** (`RATE=2` → ~6 requests/second over the three pages, 30 s): 184 requests, 0 failed, every check
passed (the dashboard pages stayed signed in), but p95 = 373–421 ms, so the 300 ms threshold **failed**. The cause is
the server, not the pages: ~6 req/s × ~250 ms of work keeps one PHP worker busy more than 100% of the time, so
requests queue. This is the limit of the development server, not a result for NFR-02.

The **200 requests/second** target needs real hosting (PHP-FPM or
Octane with several workers) and is measured with k6 after the deploy (Week 8 part 3):

```bash
sail artisan loadtest:seed && sail artisan loadtest:cookie
docker run --rm --network host --user "$(id -u):$(id -g)" -v "$PWD":/app -w /app grafana/k6 run \
  -e DOMAIN=lvh.me -e RATE=5 tests/load/amanah.js
```

`tests/load/amanah.js` runs the three pages at `RATE` requests/second each and fails if any p95 ≥ 300 ms or
more than 1% of requests fail.
