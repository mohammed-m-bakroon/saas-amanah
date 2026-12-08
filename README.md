# Amanah

**Online donations for charities, as a service.** A charity registers and within minutes has its own donation site on
`{name}.amanah.app`, a dashboard for its team, Stripe payments straight into its own account and a monthly plan.
Arabic and English throughout, right to left included.

Built by one developer in 8 weeks as a portfolio project: Laravel 12, Livewire 3, MySQL, Redis, Stripe Cashier and
Stripe Connect. ("Amanah" is a working name.)

![The demo charity's public site](docs/screenshots/public-home.png)

## Try it

- **Live demo:** coming with the deploy.
- **Locally:** run `sail artisan demo:seed`, open http://lvh.me/login and press **Try the demo**. You land in the dashboard
  of *Al-Noor Community Aid*, a made-up charity with five campaigns, ~1,250 gifts, monthly donors, a team of three and
  an activity log. You can open every page; nothing can be changed there, and its Donate button takes no money.

## Screenshots

| | |
|---|---|
| ![Charity dashboard](docs/screenshots/dashboard.png) | ![Campaign page with the donation form](docs/screenshots/campaign-page.png) |
| Dashboard: this month's numbers, 30-day chart, what needs attention | Campaign page: live total, donation form, sharing |
| ![Campaigns](docs/screenshots/campaigns.png) | ![Donors](docs/screenshots/donors.png) |
| Campaigns from draft to archived | Donors, with real names also for gifts that are anonymous in public |
| ![Arabic dashboard, right to left](docs/screenshots/dashboard-ar.png) | ![Dark mode](docs/screenshots/dashboard-dark.png) |
| Arabic, right to left | Dark mode |
| ![Activity log](docs/screenshots/activity.png) | <img src="docs/screenshots/phone-campaign.png" alt="Campaign page on a phone" width="260"> |
| Activity log: who changed what | On a phone |

## What it does

**For a charity**
- Register, verify the email, set up logo, currency and language in a short wizard (14-day free trial, no card).
- Public site on its own subdomain: headline, about, impact numbers, FAQ, contact, the order of sections, campaigns.
- Campaigns in both languages with a goal and end date: draft → published → completed → archived, plus news updates.
- Donations through Stripe Checkout, once or monthly, **paid into the charity's own Stripe account** (Stripe Connect).
  The donor gets a PDF receipt in their language by email and can stop a monthly gift from a link.
- Donors list, CSV export (queued, emailed as an expiring link), dashboard numbers and an activity log.
- A team with roles (Owner, Admin, Accountant), invitations by email, and one login for several charities.
- A monthly or yearly plan (Starter / Pro / Enterprise) with limits; unpaid → the charity becomes read-only, never deleted.

**For the platform owner**
- Super Admin panel: MRR, charities by status, trial → paid conversion, past-due payments, donation volume.
- Open any charity's dashboard read-only to help it, suspend/reactivate, extend a trial, all written to an admin log.
- One health page: failed jobs (with Retry), queue workers, stuck webhooks, scheduled tasks, backups, latest Sentry errors.

## Architecture

A modular monolith (`app/Domain/{Accounts, Tenancy, Billing, Campaigns, Donations, Donors, Reporting, Platform}`)
with **one database and a `tenant_id` on every tenant table**. Tenancy is written by hand, not taken from a package.

```mermaid
flowchart LR
    V([Visitor / member]) -->|"sawt.amanah.app"| RT[ResolveTenant middleware]
    RT -->|binds| TM[(TenantManager)]
    RT --> APP[Livewire pages & controllers]
    APP --> M[Tenant models<br/>BelongsToTenant]
    M -->|"WHERE tenant_id = ?<br/>throws if none bound"| DB[(MySQL)]
    APP -->|Checkout on the charity's account| S[Stripe]
    S -->|signed webhooks| WH[Webhook controller]
    WH -->|"unique event id"| Q[[Redis queue · Horizon]]
    Q -->|tenant re-bound per job| RD[RecordDonation]
    RD --> DB
    RD --> R[Receipt PDF + email]
    RD --> SUM[Daily summaries]
```

**Decisions worth knowing**
- **Fail closed.** A tenant model queried with no charity bound throws instead of returning everyone's rows. Writing a
  row into another charity throws too. Cross-charity reads exist only behind an explicit `withoutTenancy()`.
- **Isolation is tested.** `IsolationTest` runs the same checks against every tenant model, and CI fails if a table with
  a `tenant_id` column has a model without the tenant trait.
- **Queued jobs carry the charity.** `tenant_id` is added to every job payload and bound again before the job runs.
- **Money is integers** (minor units per currency, 3 digits for KWD) and amounts always come back **from Stripe**,
  never from the browser. Webhooks are idempotent: unique event ids and unique payment references, so a retried or
  out-of-order event never counts a gift twice.
- **Read-only mode is enforced in one place.** `ReadOnlyGuard` hooks every Livewire action, so a new write action is
  blocked for unpaid charities, platform admins and the demo without extra code.
- **Pages stay fast at size.** Dashboard numbers come from stored daily summaries, lists use cursor pagination, and the
  indexes were chosen by measuring with 500,000 donations (see below).

## Quality and numbers

- **590+ Pest tests** on every push (CI: Pint, PHPStan level 6, Pest with coverage ≥ 80%; currently 97%). `main` is protected.
- **Load test:** 500,000 donations across 20 charities. Median / p95 per page, measured locally with k6:
  donation page 76 / 155 ms, donors list 130 / 208 ms, dashboard 181 / 239 ms. Details and the queries the test
  fixed (890 ms → 4 ms) are in [`docs/hardening.md`](docs/hardening.md).
- **Security pass** against the OWASP Top 10: security headers, rate limits on login, registration, donations and links,
  breached-password check in production, signed and expiring links, no card data ever touches the server.
- **Operations:** Horizon for the queue, Sentry for errors (tagged by charity, no personal data), a daily database backup
  kept 7 days with a tested restore, daily jobs that report to the health page.

## Run it locally (Laravel Sail)

Requires Docker.

```bash
composer install
cp .env.example .env
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate
./vendor/bin/sail artisan storage:link
./vendor/bin/sail npm install && ./vendor/bin/sail npm run build
./vendor/bin/sail artisan demo:seed        # the demo charity
./vendor/bin/sail artisan horizon          # queue worker (receipts, emails, exports, webhooks)
```

| URL | Serves |
|---|---|
| http://lvh.me | Platform: registration, login, Super Admin (`/admin`) |
| http://demo.lvh.me | The demo charity's public site |
| http://{subdomain}.lvh.me | Any charity |
| http://localhost:8025 | Mailpit (every email sent locally) |

`lvh.me` is a public domain whose every subdomain points to `127.0.0.1`, so new charities work at once without editing
the hosts file. `SESSION_DOMAIN=.lvh.me` shares the login across subdomains. Make yourself a Super Admin with
`sail artisan platform:admin you@example.com`. Stripe needs test keys in `.env` and `sail artisan billing:sync-plans`.

In production the same setting is the real domain (`TENANCY_CENTRAL_DOMAIN=amanah.app`) with a wildcard DNS record
`*.amanah.app`. Tests use `amanah.test` from `phpunit.xml` and need no DNS.

## Quality checks (same as CI)

```bash
./vendor/bin/sail composer lint      # Pint
./vendor/bin/sail composer analyse   # PHPStan level 6
./vendor/bin/sail test               # Pest
```

## More

- [`PLAN.md`](PLAN.md): the 8-week plan with requirements (FR/NFR) and where each one is enforced.
- [`docs/hardening.md`](docs/hardening.md): security checklist and load-test results.
- [`design-system/amanah/MASTER.md`](design-system/amanah/MASTER.md): colors, type and components.
