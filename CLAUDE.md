# Amanah — project context for Claude

Multi-tenant SaaS for nonprofits (charities). A charity registers, gets `{subdomain}.amanah.app` with a donation
site + dashboard, and pays a monthly subscription. Portfolio/CV project: 1 developer, 8-week MVP.
Full plan with week-by-week checklists: `PLAN.md` (derived from the SRS doc). Working name "Amanah" is temporary.

## Status (updated 2026-12-02)

- **Week 1 is DONE**: scaffold, CI, tenancy core, isolation tests. CI green, `main` protected.
- **Week 2 is split into 3 PRs**:
  1. `week-2/registration` (merged, PR #2): Livewire 3, AR/EN + RTL layout, FR-01 registration, FR-02
     verification → `active`, login/logout, tenant `/dashboard` (auth + verified + `EnsureTenantMember`).
     Acceptance test: `tests/Feature/Accounts/CharitySignupFlowTest.php`.
  3. `week-2/team` (built): FR-04 `Invitation` model (tenant-scoped) + `InviteMember` / `AcceptInvitation` /
     `RemoveMember` actions, Team page `App\Livewire\Tenant\TeamMembers` at `/team` (invite form = rows of
     email + role, "Add another member" adds a row, max `tenancy.invitation_batch_limit` = 20 rows; all rows are
     validated first with errors under each row, nothing is sent until all are valid; the user chose rows over a
     paste box), accept link
     `InvitationController` at `/invitations/{invitation}` (signed; signature never expires, expiry =
     `expires_at` → friendly 410 page; resend extends the same link). Policies in `TenantPolicy`: Owner invites
     any role, Admin not Owner; nobody removes themselves; only Owners remove Owners; never the last Owner.
     FR-05: header "Switch charity" menu + central `/charities` chooser (`User::homeUrl()` sends multi-charity
     users there). Merged as PR #4 → **Week 2 is complete** (2026-11-30). Laravel Boost added in PR #5.
  2. `week-2/onboarding` (merged, PR #3): FR-03 wizard `App\Livewire\Tenant\OnboardingWizard` at `/onboarding`
     (logo → currency → locale; the color step was removed in `site/unified-style`, saved per step). `tenants.onboarded_at`; `EnsureTenantOnboarded` sends
     Owner/Admin from the dashboard to the wizard until done. `TenantPolicy::updateSettings` (Owner/Admin, bound
     tenant only). Branding = settings JSON (`logo_path`, `primary_color`, `secondary_color`, `currency`,
     `locale`) read through `Tenant` accessors (colors validated as #rrggbb again on output → CSS vars
     `--brand-primary/secondary`). Currencies + minor-unit digits in `config/tenancy.php`.
  3. `week-2/team`: FR-04 invitations (signed URL, expiry) + Policies, FR-05 tenant switcher.

- **Week 5 (campaigns) is split into 2 PRs**:
  1. `week-5/campaigns` (built, based on `ui/design-system`): `App\Domain\Campaigns` — `Campaign` model
     (spatie/translatable `title`/`description`, **both AR and EN required**), `CampaignStatus` enum with forward-only
     `transitionTo()` (draft → published → completed → archived; can't publish past `ends_at`; only drafts can be
     deleted; completed/archived not editable). `status`/`raised_amount` not mass assignable; `currency` copied from
     the tenant at creation. `App\Support\Money` (typed amount ↔ minor units, Arabic digits, `format()` via intl).
     Livewire `Tenant\Campaigns` (`/campaigns`) + `Tenant\CampaignForm` (`/campaigns/create`, `/campaigns/{campaign}/edit`).
     `TenantPolicy::viewCampaigns` (every member, incl. Accountant) / `manageCampaigns` (Owner/Admin).
     `<x-progress-bar>` for FR-13.
     Merged as PR #7.
  2. `week-5/public-page` (built): public charity home `/` on the subdomain (`tenant.home`, guests allowed) →
     `<x-layouts.public>` (brand band in the charity color, language switch, footer) listing **published** campaigns
     only, newest featured wide. Shared `<head>` is `resources/views/partials/head.blade.php` (both layouts).
     `Tenant::brandTextColor()` picks dark/white text for the brand color by WCAG contrast → CSS var
     `--brand-on-primary`. Percent is shown as text next to `<x-progress-bar fill="...">` (light brand colors).
     No Donate button and no live polling yet: both come with donations in Week 6. Plan limits (FR-09) wait for billing.
- **Weeks 3–4 (subscriptions)** — `week-3/subscriptions` (built): Cashier 16 with **`Tenant` as the Billable**
  (the charity pays). See "Billing" below. `week-3/plan-limits` (merged): FR-09. `week-4/read-only` (merged): FR-10 →
  Weeks 3–4 done.
- **Week 6 (donations)**, ~3 PRs: 1. `week-6/connect`: FR-19 (PR #17 was merged, then reverted by mistake in #18;
  re-applied as the first commit of part 2). 2. `week-6/donations` (merged, PR #19): FR-14/15/16, see "Donations" below.
  3. `week-6/receipts` (built): PDF receipts/emails (FR-17), stop link (FR-16), anonymous (FR-18), rate limits (NFR-04).
  The user approved **mpdf/mpdf** (dompdf breaks Arabic letter joining). Merged as PR #20 → **Week 6 is done**.
- **Week 7 (donors, reports, admin)**, 3 PRs: 1. `week-7/donors` (built): FR-20/21, see "Donors" below.
  2. `week-7/dashboard` (built): FR-22 summaries + FR-23 activity log, see "Reporting" below.
  3. `week-7/admin` (built): FR-24 Super Admin panel, see "Platform" below.

## Week 9 — peer-to-peer fundraising (`app/Domain/Fundraising`, 3 PRs)

- Decided with the user: supporters need an **account** (any verified user, not a member; central `/join` = `Auth\Join`,
  no charity created; verify → back to `url.intended`), **approval on by default**, plan feature `peer_to_peer`
  (`features` in config/billing.php, `Plan::allows()`, `PlanLimits::allowsFundraising()`): Starter off, Pro/Enterprise/trial on.
- PR 1 `week-9/fundraisers` (built): `Fundraiser` (tenant-scoped; slug `name-xxxxxx`; one per user per campaign;
  `FundraiserStatus` pending/live/hidden/closed; title/story in one language; goal/raised/donations_count in minor units).
  `campaigns.fundraising_enabled` (default off) + `fundraisers_need_approval` (default on) — no dashboard UI yet (PR 2).
  `Actions\StartFundraiser` holds every rule (charity accepts donations, not read-only/demo, campaign open + enabled, plan).
  Public: `GET/POST /donate/{campaign}/fundraise` (auth+verified, `throttle:fundraiser-start`), `GET /fundraisers/{slug}`
  (pending/hidden = owner only), `POST /fundraisers/{slug}` → `DonationController::storeForFundraiser`. The gift form is
  `tenant/partials/donation-form`. Checkout metadata `fundraiser_id` (session + subscription) → `StripeGateway::fundraiserFrom()`
  (same campaign only) → `RecordDonation(fundraiser:)` sets `donations.fundraiser_id` + increments the page in the same transaction.
- PR 2 `week-9/fundraisers-dashboard` (built): CampaignForm section "Supporter fundraising" (two `<x-form.toggle>`; saved only
  when `PlanLimits::allowsFundraising()`, else a "Pro and Enterprise" note and the stored values stay). Livewire
  `Tenant\CampaignFundraisers` at `/campaigns/{campaign}/fundraisers` (manageCampaigns = Owner/Admin): status filter + paging are
  plain GET links (`#[Url] filter/page`, simplePaginate) so they work read-only; `changeStatus(id, to)` →
  `Actions\ChangeFundraiserStatus` (`FundraiserStatus::canTransitionTo()`: pending→live/hidden, live→hidden/closed,
  hidden→live/closed, closed final; `InvalidFundraiserTransition`) + activity `FundraiserApproved/Hidden/Shown/Closed`
  (properties `title`, `name` = supporter; `:name` placeholder added to `Activity::sentence()`). `Campaign::fundraisers()`;
  campaigns table "Fundraisers" icon with a pending-count badge; overview alert "N pages waiting for approval".
  Tests: `tests/Feature/Fundraising/FundraisersDashboardTest.php`.
- PR 3 `week-9/fundraisers-growth` (built): `fundraisers.display_name` (≤60, null = account name) → `Fundraiser::publicName()`
  everywhere visitors see the supporter (page, leaderboard, activity log); the dashboard shows the account + "Shown as".
  "Top fundraisers" on the campaign page (`DonationController::TOP_FUNDRAISERS` = 5; live + closed pages with money, by
  raised). `Notifications\FundraiserGiftReceived` (queued, ids only, donor by `Donation::publicName()`) sent by
  `RecordDonation` for every new linked gift unless the donor email = the supporter's. Central `/my-fundraisers`
  (`MyFundraisersController`, auth+verified, cross-tenant via `withoutTenancy()`, suspended charities left out);
  `User::homeUrl()` sends member-less users with pages there (`Fundraiser::existsForUser()`), header link in
  `<x-layouts.app>`. Sitemap lists live + closed pages. Tests: `tests/Feature/Fundraising/FundraisersGrowthTest.php`.
- Earlier PR 3 plan: leaderboard, "My fundraisers",
  "someone gave on your page" email, sitemap.

## Week 8 — hardening (`week-8/hardening`, results in `docs/hardening.md`)

- Security: `SecurityHeaders` middleware (appended globally; HSTS only on HTTPS in production); login limited per
  email+IP and per IP (`Login::MAX_ATTEMPTS_PER_IP`); registration 5/IP/hour (`Register::MAX_PER_HOUR`); production
  passwords checked against breaches (`Password::defaults` in AppServiceProvider); session cookie secure by default
  in production; `composer audit` in CI. No CSP yet (Livewire/Alpine need inline scripts + eval).
- Load test: `sail artisan loadtest:seed [--charities=20 --donations=500000] [--clean]` (charities `load-NN`, owner
  `loadtest-owner@example.test`, never in production; ~9 min locally) and `sail artisan loadtest:cookie` (session cookie
  → `storage/app/private/loadtest/cookie.txt` for k6). k6 script: `tests/load/amanah.js` (runs via the grafana/k6 image).
- `User::isMemberOf()` remembers answers per user instance; `EnsureTenantMember` calls `forgetMemberships()` at the
  start of every request, and the actions that add/remove members call it too. **New code that attaches/detaches
  tenant_user → call `forgetMemberships()`.**
- Indexes added from the 500k test: `donations.paid_at`, `donors (tenant_id, first_donated_at)`, `tenant_daily_summaries.date`.
- `sail exec` runs as **root** (leaves root-owned files in storage/): use `sail exec -u sail …` or `sail php`.

## Week 8 — monitoring (`week-8/monitoring`)

- **Horizon** (laravel/horizon) runs the Redis queue: `sail artisan horizon` replaces `queue:work` (restart it after
  changing job code). Dashboard `/horizon` on the **central domain only**, middleware `web, auth, verified,
  EnsureSuperAdmin` (404 for others) + gate `viewHorizon` = `administer-platform` (HorizonServiceProvider).
  `horizon:snapshot` every 5 min. "Queue dashboard" link in the admin sidebar (Operations) and on `/admin/health`.
- **Sentry** (sentry/sentry-laravel): off unless `SENTRY_LARAVEL_DSN` is set; `Integration::handles()` in bootstrap/app.php;
  no PII / SQL bindings (package defaults); `TenantManager::bind()` sets the scope tags `tenant_id` + `tenant` (removed on
  unbind). Check with `sail artisan sentry:test`.
- **Backups:** `backup:database` (daily 01:30) = `mysqldump --single-transaction` (password via `MYSQL_PWD` env, never on the
  command line) → gzip → `database/amanah-Y-m-d-His.sql.gz` on `filesystems.backup_disk` (`BACKUP_DISK`, default local disk
  `backups` = storage/app/backups; use an S3-type disk in production) → files older than 7 days deleted. MySQL/MariaDB only.
  Restore tested with the 500k data (~2 min). **Check free disk space before big restores/seeds.**
- `SystemHealth`: "Queue workers (Horizon)" check (redis queue only: not reachable / not running = problem, paused = warning)
  and the backup row, judged by the **newest `.sql.gz` on the backup disk** (so a hand-run backup counts; none = warning,
  older than 26 h = warning, a scheduled run that failed after it = problem), not by the scheduler report alone.
- `/admin/health` = one monitoring page (the user's choice): checks + **Background jobs** card (`Platform\QueueOverview`, read
  from Horizon's Redis repositories: per minute, last hour, waiting, failed 7 days, latest failed with **Retry** → `POST
  admin.health.retry` → `Actions\RetryFailedJob` (Horizon's retry + removes the `failed_jobs` row, logged `JobRetried`, limiter
  `admin-retry`), latest jobs) + **Latest errors** card (`Platform\SentryIssues`: Sentry API with a read-only token
  `SENTRY_API_TOKEN` + `SENTRY_ORG` + `SENTRY_PROJECT`; API region from the DSN host (`.ingest.de.` → `https://de.sentry.io`)
  or `SENTRY_API_URL`; cached 60 s; off/unreachable states; only https *.sentry.io links printed). Tests mock the Horizon
  repositories and `Http::fake()` Sentry. phpunit.xml forces `SENTRY_LARAVEL_DSN` and `SENTRY_API_TOKEN` empty: with a DSN in
  .env, test runs had sent their deliberate errors to Sentry. Local Sentry: org `amanah-s0`, project slug `php-laravel` (EU).
- Ubuntu's disk (with Docker + MySQL data) lives on `D:\WSL\Ubuntu` since 2026-12-05 (C: had filled up).

## Week 8 — demo (`week-8/demo`)

- `sail artisan demo:seed` builds/rebuilds the demo charity "Al-Noor Community Aid" on `tenancy.demo_subdomain` (`demo`,
  also reserved): team (Owner `demo-owner@example.com`, Admin, Accountant; random passwords), 5 campaigns, ~1,250 gifts over
  90 days, monthly gifts, updates, activity, site content, a 1-year trial. Same numbers every run (`mt_srand`), dated from today;
  keeps the tenant row (wipes every `tenant_id` table). Scheduled daily 04:00 as `demo:seed --refresh` (only if it exists;
  in `SystemHealth::tasks()`).
- **Look only:** `Tenant::isDemo()` → `ReadOnlyGuard` applies the Inspection rule (only `$` helpers and
  `#[AllowedWhenReadOnly]` with `storesNothing` true), blue banner in the dashboard layout, donation form shown
  (`Tenant::showsDonationForm()`) but POST refused. "Try the demo" on `/login` (`Login::enterDemo()`) logs in as the Owner
  without a password (`App\Domain\Platform\DemoCharity`); welcome page links to the demo site.
- Admin panel: "Demo" badge on the charities list + detail page; **every platform number leaves the demo out**
  (`Tenant::query()->withoutDemo()`, `DemoCharity::leaveOut($query)` for donations/summaries): counts, trials, conversion,
  donation totals, newest charities, sign-up chart, `/admin/donations`. New platform numbers → use them too.
- README screenshots (`docs/screenshots/`) were taken with headless Chrome on Windows over CDP. Windows Chrome/Edge refuse
  `lvh.me` (ERR_BLOCKED_BY_CLIENT), so the script used `*.localhost` names and answered them through Node from `*.lvh.me`.

## Billing (app/Domain/Billing)

- Plans + placeholder prices (Starter $19 / Pro $49 / Enterprise $99, yearly = 10×) and limits in `config/billing.php`;
  `Plan` value object. Stripe objects use **fixed ids, nothing in .env**: product `amanah_{plan}`, price lookup key
  `amanah_{plan}_{monthly|yearly}`. `sail artisan billing:sync-plans` creates/updates them (changed amount → new price,
  old one archived). `StripePrices` resolves lookup key → price id (cached 1 h).
- FR-07: `RegisterCharity` sets `trial_ends_at` = 14 days (Cashier generic trial, no card). Trial limits = `trial_plan` (pro).
- `Tenant::currentPlan()`: valid subscription → plan by Stripe product; generic trial → trial plan; else null.
  `Cashier::keepPastDueSubscriptionsActive()` so past_due keeps the plan during the FR-10 grace period.
- `App\Domain\Billing\Models\Subscription` extends Cashier's and uses `BelongsToTenant` (tenant_id, not user_id);
  Cashier's migrations are not used (`2026_12_01_000000_create_billing_tables` replaces them; `tenants.stripe_customer_id`
  was renamed `stripe_id`).
- Webhooks: `Cashier::ignoreRoutes()`; `POST /stripe/webhook` on the **central domain only**, no session/CSRF
  (bootstrap/app.php) → `Webhooks\StripeWebhookController` finds the charity by Stripe customer and runs Cashier's
  handler inside `TenantManager::runAs()`; unknown customers are acknowledged and ignored. Signature checked when
  `STRIPE_WEBHOOK_SECRET` is set.
- `/billing` (`Tenant\Billing`, `TenantPolicy::manageBilling` = **Owners only**): status card, monthly/yearly toggle,
  plan cards; choose → `StartCheckout` (Stripe Checkout, remaining trial days carried over); subscribed → Customer
  Portal for change/cancel/card/invoices. Overview alerts the Owner 3 days before the trial ends, when it ended, and
  on a failed payment.
- FR-09 `PlanLimits` (`limits` in config/billing.php, null = unlimited): published campaigns ≤ `active_campaigns`
  (checked in `Campaigns::publish`); members **+ pending unexpired invitations** ≤ `team_members` (checked for the whole
  invite batch before anything is sent, and on resend of an expired invitation; refreshing a pending one needs no seat).
  No plan → nothing new can be published/invited. Downgrades never unpublish or remove anything. Errors are
  `PlanLimitReached` (translated). `/billing` shows "Plan usage". `TenantFactory` gives new tenants a 14-day trial
  (= Pro limits) like `RegisterCharity`; use `->withoutPlan()` for a charity with no plan. `subscribeTenant($t, 'amanah_starter')`
  in tests/Pest.php gives a local subscription.
- FR-10 read-only mode (`TenantStatus::ReadOnly`): `Billing\Actions\SyncTenantAccess` decides the status —
  payment missing longer than `billing.grace_days` (7, counted from `tenants.past_due_at`, set/cleared from the
  subscription status past_due/unpaid) → read-only (`ReadOnlyReason::Payment`); **no plan** (trial ended or
  subscription ended) → read-only right away (`NoPlan`); otherwise active. Owners get `CharityIsReadOnly` once.
  Runs after **every Stripe webhook** (so paying lifts it at once) and daily via `billing:check-access`
  (routes/console.php, 03:00). `invoice.payment_failed` (subscription invoices) emails Owners `PaymentFailed` on every
  attempt. Pending/suspended charities are never touched.
- Blocking: `Tenancy\ReadOnlyGuard` hooks Livewire `call` and answers **423** for every action while the bound charity
  is read-only, except components/methods marked `#[AllowedWhenReadOnly]` (Billing, `addRow`, `clearSearch`…) and
  Livewire's `$`/`_` helpers. Pages still render; the layout shows a banner; livewire-errors.js shows the 423 text.
  **New Livewire write actions are blocked automatically; mark only actions that store nothing (or billing).**
- Tests never hit Stripe: `fakeStripe([...routes])` (tests/Pest.php → `Tests\Fixtures\FakeStripeClient`, plugged into
  stripe-php) runs the real Cashier code; `stripeWebhook($type, $object)` posts a correctly signed event.
  stripe-php sends booleans as `'true'`/`'false'` strings.
- Local Stripe: test keys in `.env`; Stripe CLI is in `~/.local/bin/stripe` (installed without sudo);
  `stripe listen --forward-to http://lvh.me/stripe/webhook`. The Customer Portal must be saved once in the
  Stripe dashboard (test mode) before "Manage subscription" works.

## Donations (app/Domain/Donations)

- Stripe Connect, decided with the user: **Stripe-hosted onboarding, full Stripe Dashboard accounts, direct charges**
  (donors pay the charity's own account), **Stripe covers losses**, the charity pays Stripe's fees, **no Amanah fee**
  (`config/donations.php` `application_fee_percent` = 0). The platform Stripe account is in the UAE (AED); new
  connected accounts default to country AE. Saudi Arabia isn't a Stripe country → a later Tap/HyperPay gateway.
- `Contracts\PaymentGateway` (bound to `Gateways\StripeGateway` in AppServiceProvider): `onboardingUrl()` creates the
  account once (row lock against double clicks) + an Account Link; `syncAccount()` reads the account and stores
  `tenants.stripe_details_submitted/charges_enabled/payouts_enabled`; a 403 from Stripe (charity disconnected Amanah)
  clears the account. `Tenant::acceptsDonations()` = account + charges_enabled.
- stripe-php raises Stripe's `Stripe-Notice` response header ("use Accounts v2") as E_USER_WARNING, which Laravel
  turns into an exception in requests: wrap such calls in `StripeGateway::quietly()` (logs it instead).
- `/payments` (`Tenant\Payments`, `TenantPolicy::managePayments` = Owners only): connect / continue setup / ready.
  Return URL `?stripe=return`, refresh URL `?stripe=refresh` (expired link message). Overview alerts the Owner until
  donations are on.
- `POST /stripe/connect/webhook` (central domain, `StripeConnectWebhookController`): account.* events → find the
  charity by `stripe_account_id` → `syncAccount()` (never trusts the event body). Secret
  `STRIPE_CONNECT_WEBHOOK_SECRET`, falling back to `STRIPE_WEBHOOK_SECRET` (the CLI signs both the same).
  Locally: `stripe-listen` alias also has `--forward-connect-to http://lvh.me/stripe/connect/webhook`.
- Donating (FR-14→16): public `/donate/{campaign}` (`Tenant\DonationController`, guests; published campaigns only,
  404 otherwise; form only when `acceptsDonations()` and `Campaign::isOpenForDonations()`). Whole amounts only
  (`config/donations.php` presets/min/max; a typed `custom_amount` wins, Arabic digits ok); POST is `throttle:10,1`.
  `PaymentGateway::donationCheckoutUrl()` = Checkout Session **on the connected account** (`stripe_account` option),
  `mode=payment` or `subscription` (monthly price_data), metadata `tenant_id/campaign_id/frequency`, no fee.
  `/donate/{campaign}/thanks?session_id={CHECKOUT_SESSION_ID}`: `PaymentGateway::confirmCheckout()` reads the session
  (and a monthly gift's first invoice) **from Stripe** and records it right away; never from browser data. Same
  references as the webhook, so the two never double count.
- Recording (NFR-03): Connect webhook stores `checkout.session.completed|async_payment_succeeded`, `invoice.paid`,
  `customer.subscription.deleted` in `webhook_events` (unique Stripe event id; a duplicate already processed is
  dropped, an unprocessed one is re-dispatched) → `Jobs\ProcessDonationEvent` (queued, tenant bound by QueueTenancy)
  → `StripeGateway::processDonationEvent()` re-reads the session/invoice/subscription from the charity's account and
  checks metadata `tenant_id` → `Actions\RecordDonation`: `donations.stripe_reference` unique (session id once,
  invoice id per month) + `raised_amount` increment in one transaction. Monthly: `RecurringDonation` per subscription
  (firstOrCreate; invoice.paid can come before checkout.session.completed).
- Receipts (FR-17): a **new** donation from `RecordDonation` dispatches `Bus::chain([GenerateReceiptPdf, SendReceiptEmail])`
  (a duplicate returns null → no second receipt). `Receipts\ReceiptGenerator::ensure()` takes the number from
  `tenants.last_receipt_number` under `lockForUpdate` (`donations.receipt_number`, unique per tenant, code `SAWT-0042`),
  renders `resources/views/receipts/pdf.blade.php` with mPDF in the donor's locale (tables + inline CSS only; `<bdo dir="ltr">`
  around amounts/URLs; logos shrunk to 400 px into `storage/framework/cache/mpdf`) and stores it on the private `local` disk
  (`Donation::RECEIPT_DISK`). `SendReceiptEmail` sends `DonationReceipt` once (`receipt_sent_at`) with the PDF attached, a
  signed download link (`/receipts/{donation}`) and, for monthly gifts, the signed stop link. Tests: `Storage::fake(Donation::RECEIPT_DISK)`.
- Donor choices travel in the Checkout metadata: `anonymous` ('1'/'0') and `locale` → read back with `DonorDetails::from()` and stored
  on donations/recurring_donations. Anonymous = `Donation::publicName()` ("Anonymous donor"); the charity still sees the name.
- Stop a monthly gift (FR-16): `/monthly-gifts/{recurringDonation}/stop` (signed, no expiry; GET = confirm page, POST to the
  same signed URL) → `PaymentGateway::cancelRecurring()` cancels on the connected account (resource_missing → just marked).
- Rate limits (NFR-04): named limiters in AppServiceProvider (`donation-start` 10/min, `donation-thanks` 20/min,
  `donor-links` 10/min). **Plain `throttle:X,1` shares one counter for every route of a host** — use named limiters.
- Public live total: Livewire `Public\CampaignProgress` (`wire:poll.15s.visible`) on the donation and thanks pages.
- Local: the Stripe CLI (1.55) did **not** forward events of the connected account (`--forward-connect-to` set; no
  request ever reached the app, even with `--api-key`), so locally one-time gifts are recorded by the thanks page.
  Webhooks are processed by the queue worker (`amanah-queue` alias, now `sail artisan horizon`). To replay a missed
  Connect event, sign it with the local secret and POST it (done once in Week 6). Test card 4242 4242 4242 4242.
- Tests: `stripeAccount()`, `stripeConnectWebhook()` (StripeConnectTest), `checkoutSession()`, `donationWebhook()`
  (tests/Pest.php). FakeStripeClient responses accept `'headers' => [...]`; `accountOf($route)` = Stripe-Account
  header. `submitHtmlForm()` sends only checked radios/checkboxes; `livewireUpdate($host, $snap, '')` = a poll.

## Donors (app/Domain/Donors)

- FR-20: `Models\Donor` (tenant-scoped) = one row per **lower-cased email** per charity (unique `(tenant_id, email)`):
  latest name, `donations_count`, `first/last_donated_at`. `Actions\AttachDonor` runs inside `RecordDonation`'s
  transaction (row lock; a duplicate payment rolls it back too) and sets `donations.donor_id` (null when Stripe gave no
  email). The migration linked existing donations once. Totals are **summed from donations per currency** (never stored).
  The value object for checkout data is `Donations\DonorDetails` (renamed from `Donor`).
- `/donors` (`Livewire\Tenant\Donors`, `TenantPolicy::viewDonors` = every member): search name/email, own cursor
  pagination (`#[Url] pageCursor` + `showPage()`, not WithPagination, so it can be `#[AllowedWhenReadOnly]`), real
  names also for donors anonymous in public (badge "Anonymous in public").
- FR-21: export form on `/donors` → `Jobs\ExportDonations` (queued; `lazy(500)`, UTF-8 BOM, CSV-injection guard
  `safeCell()`, amounts via `Money::toDecimal()`) → `exports/{tenant_id}/donations-{from}-to-{to}-{random}.csv` on the
  `local` disk → `Notifications\DonationsExportReady` with a **temporary signed** link (7 days) to `/exports/{file}`
  (`ExportController`: auth + member + viewDonors, own tenant folder only). 3 exports/min per member. Works while
  read-only. `exports:prune` (daily 03:30) deletes files older than 7 days.

## Reporting (app/Domain/Reporting)

- FR-22: `tenant_daily_summaries` (`Models\DailySummary`, tenant-scoped) = gifts + total per **UTC day** and currency.
  `Actions\RefreshDailySummary` **replaces** a day's rows from the donations (charity row locked), so it can run any number
  of times. `RecordDonation` dispatches `Jobs\UpdateDailySummary` for every new gift; `reporting:refresh-summaries`
  (`--days=2` daily 02:30, `--all` = rebuild since the first gift) is the safety net. The migration filled it once.
- `DonationStats::for($tenant)` = overview numbers: raised this/last month in the charity currency (from summaries;
  other currencies listed apart), gifts this month, donors + new this month, active monthly gifts + their monthly total.
  Acceptance test: `tests/Feature/Reporting/DashboardStatsTest.php` (numbers = raw donation sums).
- FR-23: `activity_log` (`Models\Activity`, append-only: no `updated_at`) written only through `ActivityLog::record($action,
  $subject, $properties, $user)`. `Enums\ActivityAction` holds the sentence + icon per action; details (title translations,
  email, role, dates) are copied into `properties` so entries still read after the subject is gone. "Edited" actions are
  written once per person/subject per 30 min (`quietMinutes()`). Logged: campaign create/edit/publish/complete/archive/delete,
  invite/join/remove member, site + branding saves, donations export. `/activity` (`ActivityController`, cursor pages) and the
  overview's "Recent activity" for `TenantPolicy::viewActivity` (Owner/Admin). **New key actions → add a case + log call.**
- `giveTo()` (record a gift like the webhook) is in tests/Pest.php.

## Platform (app/Domain/Platform) — Super Admin, FR-24

- `users.is_super_admin` (not fillable) is set **only** by `sail artisan platform:admin {email} [--revoke]`.
  `User::homeUrl()` sends Super Admins to `/admin`. Gate `administer-platform`.
- `/admin` on the central domain: `auth` + `verified` + `EnsureSuperAdmin` (**404** for everyone else; also a Livewire
  persistent middleware, and every action re-checks the Gate). Layout `<x-layouts.admin>` (Amanah colors, top bar).
- `/admin` = `Platform\OverviewController` → `PlatformMetrics::compute()`: charities by status, new in 30 days, on
  free trial, **MRR** (subscriptions `active|past_due` with no `ends_at`, `type=default`; trialing/ending excluded) in the
  billing currency, past-due list (grace end = `past_due_at` + `billing.grace_days`), donation volume (30 days, from
  `tenant_daily_summaries`). `PriceCatalog` reads each subscription item's Stripe price (amount + interval) once and
  caches it **forever** (Stripe prices are immutable); if Stripe fails it uses the plan's monthly price and the card
  says "estimated".
- `/admin/charities` (`Livewire\Platform\Charities`, WithPagination, `#[Url]` search name/subdomain/member email +
  status filter) and `/admin/charities/{tenant}` (`CharityDetail`: owners, plan, Stripe, "Numbers" card read inside `runAs`,
  "Recent charity activity" = latest 10 entries of the charity's own FR-23 log (read inside `runAs`) with "See the full log"
  → read-only view started on `/activity` (`POST admin.charities.inspect` with `to=activity`), then "Admin history").
- Cross-tenant reads: `Model::withoutTenancy()` or `withoutGlobalScope(TenantScope::class)` inside eager loads/whereHas.
- **View a charity read-only** (`Platform\Inspection`, chosen by the user over full access/impersonation): "Open dashboard
  (read-only)" on `/admin/charities/{tenant}` → `POST admin.charities.inspect` stores the tenant id in the shared session
  (`Inspection::SESSION_KEY`, not for suspended charities, `Log::notice`) → the charity's `/dashboard`. While active (Super
  Admin + bound tenant = session id): `EnsureTenantMember` lets them in, `TenantPolicy::before()` allows every page, the
  onboarding redirect is skipped, a dark banner "Viewing … as a platform admin" + **Back to admin** (`DELETE admin.inspect.stop`).
  `ReadOnlyGuard` refuses every Livewire action (423) except `$` helpers and `#[AllowedWhenReadOnly]` ones with
  `storesNothing` true — mark actions that create/send something `#[AllowedWhenReadOnly(storesNothing: false)]` (Billing,
  Donors::export). Tests: `tests/Feature/Platform/ViewCharityTest.php`.
- **Admin activity log** (`admin_actions`, `Platform\Models\AdminAction`, append-only): written only through
  `AdminAction::record(AdminActionType, $admin, $charity, $properties)` by SuspendCharity, ReactivateCharity,
  Inspection::start and ExtendTrial (admin + charity names copied into `properties`). Column is **`charity_id`, not
  `tenant_id`** (platform table; EveryTenantTableIsScopedTest would demand the trait). `/admin/activity` (cursor pages),
  "Admin history" on the charity page, "Recent admin activity" on the overview. New admin actions → add a case + record().
- **Extend a trial** (`Actions\ExtendTrial`, 7 or 14 days): added to `trial_ends_at` (or to today when ended), then
  `SyncTenantAccess` (a read-only NoPlan charity opens). Only active/read-only charities without a valid subscription.
- **Trials ending soon**: `PlatformMetrics::trialsEndingSoon()` (free trial, ≤ 7 days, soonest first) on the overview with
  the Owner's email.
- **System health** (`Platform\SystemHealth`, `/admin/health` + overview card): failed_jobs, donation webhook events
  unprocessed > 15 min, `Queue::size()`, and each daily task of routes/console.php — they report in through a
  `ScheduledTaskFinished` listener (AppServiceProvider) into the cache (`platform.schedule.{command}`); not run / > 26 h
  late = warning, non-zero exit = problem. **New daily tasks → add them to `SystemHealth::tasks()`.**
- **Donations** (`/admin/donations`, `Platform\DonationsController`): 30-day totals (`PlatformMetrics::donationTotals()`),
  top 5 charities from the daily summaries, latest gifts across charities (cursor pages) shown by `publicName()` —
  anonymous stays anonymous for admins too.
- **Trial → paid** (`PlatformMetrics::conversion()`): verified charities that ever had a subscription (any status),
  overall + per sign-up month (6 months), overview card.
- **Waiting for verification**: `PlatformMetrics::unverified()` on the overview; charity page of a pending charity has
  "Resend verification email" (`Actions\ResendVerification`: unverified Owners only, once per 10 min per charity, logged).
- **Charities CSV** (`/admin/charities/export`, `CharityExportController`): same filters as the list
  (`Charities::filtered()`), BOM + `ExportDonations::safeCell()`, Owners' emails → logged (`CharitiesExported`),
  named limiter `admin-export`.
- Blade: don't mix inline `@php(...)` with a later `@php … @endphp` block in one view (Blade mis-parses → "unexpected
  endif"); use block form.
- Arabic plurals: write `trans_choice` translations with explicit ranges (`{1}…|{2}…|[3,10]…|[11,*]…`); a plain
  two-form Arabic string shows the first form for 3+.
- Admin shell (`<x-layouts.admin>`) = the v4 dashboard shell: white sidebar ("Platform": Overview, Charities, Donations; "Operations": System health, Admin activity — the user
  removed the status quick filters), top-bar charity search, "Platform admin" mark. Overview: 4 stat cards (MRR,
  charities, free trial, payments missing — the user preferred these over a gradient hero), new charities per day chart,
  donations, past-due table, newest charities.
- Suspend (`Actions\SuspendCharity`, active/read-only only, reason required ≤500): `status=suspended`, `suspended_at`,
  `suspension_reason`, Owners get `CharitySuspended`. `ResolveTenant` answers the subdomain with
  `errors/charity-suspended` (403). Reactivate (`ReactivateCharity`): back to active, Owners get `CharityReactivated`,
  then `SyncTenantAccess` decides (no plan → read-only). Both are logged with `Log::notice`.
- Tests: `tests/Feature/Platform/AdminPanelTest.php` (`platformSubscription()`, `stripePrice()` helpers).

## Accounts (app/Domain/Accounts)

- Users are **global**; membership is the `tenant_user` pivot (`User::tenants()`, `isMemberOf()`).
- Roles: spatie teams mode, `team_foreign_key = tenant_id`. Owner/Admin/Accountant (`TenantRole` enum) are
  **global role rows** (tenant_id null, created by a migration); assignments in `model_has_roles` carry tenant_id.
  `TenantManager` calls `setPermissionsTeamId()` on every set/forget/runAs, so role checks follow the bound tenant.
  Assign roles inside `runAs($tenant, function () { ... })`.
- Auth pages live on the central domain; `SESSION_DOMAIN=.lvh.me` shares the login with subdomains.
  `User::homeUrl()` decides where to go after login/verification.
- Locale: `SetLocale` (session → user.locale → tenant settings.locale → app.locale); languages in
  `config/app.php` `supported_locales` / `rtl_locales`; strings in `lang/ar.json`, `lang/ar/*.php`.
  Livewire persistent middleware: ResolveTenant + SetLocale (AppServiceProvider).
- PLAN.md checkboxes for Week 1 are partly stale (Docker, local subdomains, branch protection are done now).

## Stack & decisions (already made — don't re-litigate)

- **Laravel 12** (not 11 as the SRS says: 11 is EOL with unpatched CVEs). PHP 8.3 in Sail and CI.
- Modular monolith, **single DB with `tenant_id`** on every tenant table. **Hand-written tenancy** (no stancl/tenancy).
- Livewire 3 + Alpine for UI (planned), MySQL 8.4, Redis, Mailpit, Pest, Larastan level 6, Pint.
- Money always as integer minor units. Stripe (Cashier + Connect) comes in Weeks 3–6.
- Local domain: **`lvh.me`** (every subdomain → 127.0.0.1). `TENANCY_CENTRAL_DOMAIN=lvh.me`,
  `SESSION_DOMAIN=.lvh.me`. Production will be a real domain + wildcard DNS `*.domain`. Tests use `amanah.test`.

## Tenancy architecture (app/Domain/Tenancy)

- `ResolveTenant` middleware (`app/Http/Middleware`): host `{sub}.{central}` → `Tenant`; 404 unknown, 403 suspended,
  nested subdomains rejected; forgets the `subdomain` route param; unbinds after the request.
- `TenantManager` singleton: `set/forget/check/current/id/idOrFail/runAs`.
- `BelongsToTenant` trait: global `TenantScope` that **throws `MissingTenantException` when no tenant is bound**
  (fail closed); fills `tenant_id` on create; throws on writing/moving a row to another tenant;
  `Model::withoutTenancy()` is the only cross-tenant escape hatch (Super Admin/platform code).
- `QueueTenancy`: puts `tenant_id` into every queued job payload and re-binds it on processing; restores the
  previous tenant afterwards (sync driver). No per-job code needed.
- Routing (`bootstrap/app.php`): `routes/web.php` on the central domain, `routes/tenant.php` on
  `{subdomain}.{central}` behind `ResolveTenant`.
- `TenantStatus` enum: pending, active, read_only, suspended.

## UI / design system

- **Wise look (`design/wise`, the user's choice, overrides the colors/fonts/shapes described below):** `DESIGN.md` in the
  root (Wise-inspired, from VoltAgent/awesome-design-md, MIT) is the base; mapping + contrast in MASTER.md's first section.
  Lime `primary`/`accent`/`gold` is a **fill only** with ink text; brand-colored **text/icons/links/borders/rings use
  `text-primary-ink`** (`hover:text-primary-ink-hover`), never `text-primary` (1.5:1). Sage page, white cards
  `rounded-3xl`, pill buttons `rounded-full`, Inter (Latin) + Cairo (Arabic). Site tokens: forest `site`, ink `site-deep`.
- Source of truth: `design-system/amanah/MASTER.md` (made with the ui-ux-pro-max skill; its "Amanah adjustments"
  table overrides the generated values). Tokens are Tailwind `@theme` colors in `resources/css/app.css`: use
  `bg-primary`, `text-muted-foreground`, `border-input`, `bg-accent` (main conversion CTA only)… never raw hex or
  `emerald-*`/`gray-*` in new views. Font: Cairo (Bunny Fonts, both languages).
- Components: `<x-button variant="primary|accent|secondary" loading>` (`loading` = Livewire spinner),
  `<x-field ... hint="">`. Global 3px `:focus-visible` outline and reduced-motion rule live in app.css.
- **No per-charity colors any more** (`site/unified-style`, the user's choice): every public site uses the shared
  `site-*` / `gold` tokens in app.css ("giving green + gold": `bg-site` progress/selected, `bg-gold text-on-gold
  hover:bg-gold-hover` for Donate only, `bg-site-soft` tints, `bg-site-canvas` page, `bg-site-deep site-pattern` hero
  without a cover photo). `--brand-*`, `Tenant::primaryColor()/secondaryColor()/brandTextColor()` are gone; old
  `primary_color`/`secondary_color` values stay in settings JSON, unused. Receipt PDF uses the same hex values.
  (Lines above that mention `--brand-*` describe the history.)
- Dashboard UI (buttons, links, inputs) always uses Amanah tokens (`primary`), never site/gold tokens. (Historic: a charity could
  pick a color that fails contrast with white text. )
- **Layouts:** `<x-layouts.dashboard>` = charity dashboard shell (sidebar menu filtered by policies, off-canvas on
  phones via `resources/js/dashboard-nav.js`, tenant switcher in the sidebar); every tenant dashboard page uses it
  (Livewire: `#[Layout('components.layouts.dashboard')]`). `<x-layouts.public>` = charity public site.
  `<x-layouts.app>` = central domain (auth, `/charities`, invitations). Shared `<head>`: `partials/head`.
  New dashboard pages → add a menu item to a group in the dashboard layout's `$groups` with its policy.
  **Shell v4** (`ui/dashboard-v4`, "static" for every charity, chosen by the user): Amanah teal everywhere (no
  `.theme-dashboard`, no charity colors in dashboard/admin/auth; charity colors only on the public site). Fixed white
  sidebar (`border-e`), sticky white top bar (campaign search GET `/campaigns?search=`, language, `<details>` account
  menu with "Switch charity" + Log out), light grey page. **The same menu for every role**: items a member can't
  open render as `<span aria-disabled="true">` with a lock icon and the "who can" note (`Owners only` /
  `Owners and Admins only`), never as links. Every page starts with `<x-page-header title description>` (+ `actions`
  slot); content goes in `<x-card heading description :padded actions>` (`rounded-xl border border-border bg-card
  shadow-sm`). Overview = 4 stat cards, 30-day SVG bar chart (`DonationStats::daily()`), Needs attention
  (`DashboardController::alerts()`, each alert only for people who can act), Latest donations, Quick actions
  (policy-filtered), Recent campaigns, Recent activity, "Your charity" facts. Tables: icon-only row actions
  (aria-label + title). `<x-badge>` = outlined pill with a dot. Warning color: `text-warning` / `bg-warning-bg`.
  Public site v4: white sticky top bar (logo, section links, language), light hero band (or cover photo), white
  cards; `--brand-primary` is only an accent (lines, progress, Donate buttons with `--brand-on-primary` text).
- **Soft look + dark mode** (`ui/dashboard-soft`, dashboards + admin only; public site/auth unchanged): cards
  `rounded-2xl border border-border/60 bg-card shadow-soft` (`--shadow-soft` token), soft filled `<x-badge>`, `rounded-xl`
  buttons/inputs, pill search, active menu item = tinted pill + bar on the inner edge. `<x-stat-card label value icon note>`
  (inside a `<dl>`, only dt/dd children) with `<x-sparkline values type="area|bars" max label>` (own SVG, mirrored in RTL);
  per-day counts via `DonationStats::countsPerDay($query, $column, $days)`. Dark mode = `[data-theme='dark']` overrides
  the same token vars in app.css (`dark:` variant available); set only by the dashboard/admin layouts through
  `partials/theme-script` from the `amanah-theme` cookie on `SESSION_DOMAIN` (shared by admin + every subdomain),
  toggled by `<x-theme-toggle>` / `resources/js/theme.js`. **Use tokens only** (no `text-white`/`bg-white` on dark
  surfaces) so new views work in both themes.
- **Public site, professional pass** (`site/public-pro`, on top of `ui/dashboard-soft`; 5 commits, one per feature):
  canvas page + white `rounded-3xl shadow-soft` cards; charity color only as accent (progress, Donate, `color-mix` tints).
  1. Campaign page = `/donate/{campaign}` (`Campaign::isPublic()`: published **and completed**; store/thanks stay
     published-only): live money panel (`Public\CampaignProgress`: raised, bar, reached %, gifts, days left via
     `Campaign::daysLeft()`), share links (`tenant/partials/share-links`, plain links, no third-party scripts), recent
     donors by `publicName()`, phone Donate bar (`bottomBar` slot of `<x-layouts.public>`).
  2. Home section `trust` (first by default): `DonationStats::allTime()` totals (only once there are gifts), 3 steps,
     trust signs, `site.registration_number` (edited on /site). Completed campaigns listed under the open ones.
     `SiteContent::sections()` inserts a section added later **at its default position** in a saved order.
     Home = `Tenant\HomeController`.
  3. `partials/head` `$share` (canonical, Open Graph/X tags, JSON-LD with `JSON_HEX_TAG`), public layout props
     `image`/`type`/`schema`; NGO schema on home; `/sitemap.xml` (`SitemapController`). public/robots.txt is shared by all hosts.
  4. `campaign_updates` (`CampaignUpdate`, tenant-scoped, title/body per language with fallback, optional photo):
     `/campaigns/{campaign}/updates` (`Tenant\CampaignUpdates`, manageCampaigns), timeline on the campaign page,
     activity `CampaignUpdatePosted/Deleted`.
  5. FAQ: `site.faq` (≤ `SiteContent::MAX_FAQ`, both languages) + standard questions always shown (`tenant/site/faq`);
     `/privacy` + `/terms` (`LegalPageController`, plain-language template, `LAST_UPDATED`), footer links,
     "By giving you accept…" under the Donate button. **The legal text is a general template, not legal advice.**
- **Public home redesign** (`site/redesign`, on top of `site/unified-style`): hero = headline + all-time totals
  (`tenant/site/hero-text`, moved out of the trust section) + the newest open campaign as a floating card
  (`tenant/partials/featured-campaign`); "Recent gifts" strip under the hero (`tenant/partials/recent-gifts`,
  `HomeController::RECENT_GIFTS`, published/completed campaigns only, `publicName()`); campaign list = cards
  (`tenant/partials/campaign-card`, photo or green pattern + "% funded" tag). Card numbers come from
  `Campaigns\CampaignSummary::for($campaign, $tenant)` (Blade includes can't hand variables back to the parent).
  Campaign page: registration number next to the Donate button, bigger amount choices.
- **Forms & tables (Filament look, no Filament package):** dashboard forms use `<x-form.section heading description>`
  (heading beside a card on wide screens), `<x-form.input>` (prefix / suffix / prefix-icon), `<x-form.textarea>`,
  `<x-form.select>`, `<x-form.file>` (drop area + preview), `<x-form.toggle>` (role="switch"), `<x-form.actions>`
  (sticky footer), `<x-page-header title description breadcrumbs>` with an `actions` slot. The error key defaults to
  the `wire:model` value; errors/hints are linked with aria-describedby `{id}-error` / `{id}-hint`. Lists of records
  are tables (ring card, `bg-muted/60` header, row actions with icons) with `<x-badge color>`.
  `<x-field>` stays for plain (non-Livewire) HTML forms because it prints `name`.
  Overview = `Tenant\DashboardController`. Shared bits: `<x-icon name>` (Heroicons), `<x-campaign-status>`.
- **Public site content** (`ui/site-builder`, on top of `ui/dashboard-shell`): `App\Domain\Tenancy\SiteContent` reads
  `tenants.settings['site']` defensively (`Tenant::site()`): cover photo, headline/intro/about/address (per language,
  fallback to the other), up to 3 impact numbers, phone/WhatsApp/email, social links (https + host allow-list per
  network, checked on save AND on output), section order/visibility (`about, impact, campaigns, contact`; hero always
  first). Edited on `/site` (`Tenant\SiteSettings`, Owner/Admin via `updateSettings`). Texts optional, but one language
  filled ⇒ the other required. Public home renders `tenant/site/{section}.blade.php` in the charity's order; empty
  sections skip themselves. `<x-translated-field>` = one text in every language.
- Redesign status (`ui/design-system`): every existing view uses the tokens; no `emerald`/`gray`/`ml-`/`mr-` left.
  Icons are inline Heroicons SVGs (`aria-hidden`), never emoji or "✕" text.

## Tests & quality

- `tests/Feature/Tenancy/IsolationTest.php`: dataset `tenantModels` — **add every new tenant-scoped model there**
  in the same PR. `EveryTenantTableIsScopedTest` fails CI if a model with a `tenant_id` column lacks the trait.
- `tests/Fixtures/Note` is a test-only tenant model (table created in the test).
- Tests run on in-memory SQLite, forced in `phpunit.xml` (`force="true"`). `sail:install` once rewrote phpunit.xml
  to MySQL — don't let that happen again.
- `phpstan.neon` analyses `tests/Fixtures` too (so the trait is analysed through a real user).
- Commands: `sail test`, `sail composer lint` (Pint), `sail composer analyse` (PHPStan).
- CI (`.github/workflows/ci.yml`): Pint --test, PHPStan, Pest `--coverage --min=80`. Required check on `main`:
  "Pint · PHPStan · Pest".

## Gotchas learned

- `TenantManager::runAs($t, fn () => Job::dispatch())` is wrong: the PendingDispatch queues *after* runAs restores.
  Use a block closure `function () { Job::dispatch(); }`.
- Pest dataset closures are resolved against the test's parameter list — tests using the dataset must accept both
  `(string $model, Closure $make)`.
- Livewire replays persistent middleware (ResolveTenant…) in its own pipeline *before* the action runs, so
  middleware must not undo state in `finally`. ResolveTenant only binds; the tenant is unbound by an
  `app()->terminating()` hook (TenancyServiceProvider). Regression: `tests/Feature/Tenancy/LivewireOnSubdomainTest`.
- `TenantManager::bind()` also sets `URL::defaults(['subdomain' => ...])`, so `route('tenant.*')` works wherever a
  tenant is bound (requests, Livewire, jobs) and throws when none is. Don't set URL defaults anywhere else.
- `ResolveTenant` is in the middleware priority list before `SubstituteBindings` (bootstrap/app.php), so route
  model binding of tenant models (`{invitation}`, later `{campaign}`) goes through the tenant scope → 404 for
  other charities' ids.
- Shared test helper `addMember($tenant, TenantRole::X)` in tests/Pest.php.
- Plain (non-Livewire) HTML forms must be tested with `submitHtmlForm($url, [...])` (tests/Pest.php): it reads the
  real form from the page and fails if a field has no `name`. `$this->post()` with hand-made data hid a bug where
  `<x-field>` printed no `name` attribute, so the invitation sign-up form always said "required".
- `Livewire::test()` skips persistent middleware and each call is a separate request: for tenant components use
  `livewireAsTenant($tenant, Component::class)`; for the real browser path use `livewireSnapshot()` +
  `livewireUpdate()` (tests/Pest.php). Every new tenant Livewire component gets at least one real-endpoint test.
- Errors: `resources/views/errors/*` (via `<x-error-page>`, standalone: no auth/tenant/DB). Failed Livewire
  requests show a translated banner (`resources/js/livewire-errors.js`, messages in `data-error-messages` on the
  layout body); 419 reloads; 5xx keeps the debug modal when APP_DEBUG. Each domain has a `Route::fallback` so
  unknown URLs get a translated 404. New user-facing strings → `lang/ar.json`.
- Never run PHP in the container as root (`docker compose exec laravel.test ...` / `sail exec`): it leaves
  root-owned files in `storage/` and `vendor/pestphp/pest/.temp` that break later test runs. Use
  `sail php ...` / `sail test` (coverage: `sail php -d pcov.enabled=1 vendor/bin/pest --coverage --min=80`).
- Logos are on the `public` disk: run `sail artisan storage:link` once per checkout.
- In Pest files with `use Livewire\Livewire;`, a return type `Livewire\Features\...` resolves to
  `Livewire\Livewire\Features\...`; import `Livewire\Features\SupportTesting\Testable` instead.
- Git: run it inside WSL (`wsl -d Ubuntu --cd ~/code/saas-amanah -- git ...`); Windows git rejects the
  `\\wsl.localhost` path (dubious ownership). `gh` is not installed: PRs are opened from the browser.
- `artisan db:show` fails on MariaDB (performance_schema) — irrelevant now that Docker MySQL is used.

## Workflow

- **`main` is protected**: branch → push → PR → CI green → merge. Branch names like `week-2/registration`.
- Commit/push only when the user asks. GitHub: `mohammed-m-bakroon/saas-amanah` (public).
- The user communicates in English and sometimes Arabic; keep explanations simple and step-by-step,
  with exact commands to paste.

## Environment

- Windows 10 22H2 + WSL2 Ubuntu 26.04 (user `momostafa`), **Docker Engine inside Ubuntu** (no Docker Desktop).
  Laptop has 5.9 GB RAM; `C:\Users\HP-R5\.wslconfig` caps WSL at 3 GB.
- Work only in `~/code/saas-amanah` (this copy). An old Windows copy exists at `D:\xampp\htdocs\SaaS-Amanah`
  (XAMPP `.env`) — do not edit it; it's a backup.
- Run everything through Sail: `sail up -d`, `sail artisan ...`. XAMPP must be stopped (ports 80/3306).
- URLs: http://lvh.me (platform), http://sawt.lvh.me (tenant "Sawt", id 1, exists in the DB),
  http://localhost:8025 (Mailpit). DB from Windows: 127.0.0.1:3306, user `sail`, password `password`, db `amanah`.

## Open decisions (ask the user, don't assume)

- Final name & domain · prices of the 3 plans · migrate Sawt & Fajr data as first tenants? ·
  hosting: Laravel Cloud vs Forge + Hetzner (user has a Laravel Cloud account; deploy planned for Week 8 /
  once a domain is bought; choose an EU region, not US East).
- Stripe test account with Connect + Stripe CLI needed before Week 3; Sentry before Week 8.

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.3. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `vendor/bin/sail composer show --direct` to list direct dependencies with versions, or `vendor/bin/sail composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `vendor/bin/sail npm run build` or ask the user to run `vendor/bin/sail npm run dev` or `vendor/bin/sail composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `vendor/bin/sail artisan route:list`). Use `vendor/bin/sail artisan list` to discover available commands and `vendor/bin/sail artisan [command] --help` to check parameters.
- Inspect routes with `vendor/bin/sail artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `vendor/bin/sail artisan config:show app.name`, `vendor/bin/sail artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `vendor/bin/sail artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `vendor/bin/sail artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== sail rules ===

# Laravel Sail

- This project runs inside Laravel Sail's Docker containers. You MUST execute all commands through Sail.
- Start services using `vendor/bin/sail up -d` and stop them with `vendor/bin/sail stop`.
- Open the application in the browser by running `vendor/bin/sail open`.
- Always prefix PHP, Artisan, Composer, and Node commands with `vendor/bin/sail`. Examples:
    - Run Artisan Commands: `vendor/bin/sail artisan migrate`
    - Install Composer packages: `vendor/bin/sail composer install`
    - Execute Node commands: `vendor/bin/sail npm run dev`
    - Execute PHP scripts: `vendor/bin/sail php [script]`
- View all available Sail commands by running `vendor/bin/sail` without arguments.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `vendor/bin/sail artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `vendor/bin/sail artisan list` and check their parameters with `vendor/bin/sail artisan [command] --help`.
- If you're creating a generic PHP class, use `vendor/bin/sail artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `vendor/bin/sail artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `vendor/bin/sail artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== laravel/v12 rules ===

# Laravel 12

- CRITICAL: ALWAYS use `search-docs` tool for version-specific Laravel documentation and updated code examples.
- This project uses the streamlined Laravel 11+ structure: register middleware, exceptions, and routing in `bootstrap/app.php` and service providers in `bootstrap/providers.php`. There is no `app/Http/Kernel.php` or `app/Console/Kernel.php`, and commands in `app/Console/Commands/` auto-register.

## Database

- When modifying a column, the migration must include all of the attributes that were previously defined on the column. Otherwise, they will be dropped and lost.

- Laravel 12 allows limiting eagerly loaded records natively, without external packages: `$query->latest()->limit(10);`.

### Models

- Casts can and likely should be set in a `casts()` method on a model rather than the `$casts` property. Follow existing conventions from other models.

=== livewire/core rules ===

# Livewire

- Livewire allows you to build dynamic, reactive interfaces in PHP without writing JavaScript.
- You can use Alpine.js for client-side interactions instead of JavaScript frameworks.
- Keep state server-side so the UI reflects it. Validate and authorize in actions as you would in HTTP requests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/sail bin pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/sail bin pint --test --format agent`, simply run `vendor/bin/sail bin pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `vendor/bin/sail artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `vendor/bin/sail artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/sail bin pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>
