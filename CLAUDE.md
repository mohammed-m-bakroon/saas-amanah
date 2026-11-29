# Amanah — project context for Claude

Multi-tenant SaaS for nonprofits (charities). A charity registers, gets `{subdomain}.amanah.app` with a donation
site + dashboard, and pays a monthly subscription. Portfolio/CV project: 1 developer, 8-week MVP.
Full plan with week-by-week checklists: `PLAN.md` (derived from the SRS doc). Working name "Amanah" is temporary.

## Status (updated 2026-11-29)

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
     users there). **Week 2 is complete once this PR is merged.**
  2. `week-2/onboarding` (merged, PR #3): FR-03 wizard `App\Livewire\Tenant\OnboardingWizard` at `/onboarding`
     (logo → colors → currency → locale, saved per step). `tenants.onboarded_at`; `EnsureTenantOnboarded` sends
     Owner/Admin from the dashboard to the wizard until done. `TenantPolicy::updateSettings` (Owner/Admin, bound
     tenant only). Branding = settings JSON (`logo_path`, `primary_color`, `secondary_color`, `currency`,
     `locale`) read through `Tenant` accessors (colors validated as #rrggbb again on output → CSS vars
     `--brand-primary/secondary`). Currencies + minor-unit digits in `config/tenancy.php`.
  3. `week-2/team`: FR-04 invitations (signed URL, expiry) + Policies, FR-05 tenant switcher.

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
