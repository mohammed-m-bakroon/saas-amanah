<?php

/*
| FR-24: the Super Admin panel on the central domain: charities, suspend/reactivate, MRR and
| past-due subscriptions. Everyone who is not a Super Admin gets a 404.
*/

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Platform\Notifications\CharityReactivated;
use App\Domain\Platform\Notifications\CharitySuspended;
use App\Domain\Platform\PlatformMetrics;
use App\Domain\Platform\PriceCatalog;
use App\Domain\Reporting\ActivityLog;
use App\Domain\Reporting\Enums\ActivityAction;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->admin = User::factory()->create(['locale' => 'en']);
    $this->admin->forceFill(['is_super_admin' => true])->save();

    $this->tenant = Tenant::factory()->create(['name' => 'Sawt', 'subdomain' => 'sawt', 'settings' => ['locale' => 'en']]);
    $this->owner = addMember($this->tenant, TenantRole::Owner, ['email' => 'owner@sawt.org']);
});

/**
 * A subscription row as Cashier's webhook stores it, with its own price id.
 *
 * @param  array<string, mixed>  $attributes
 */
function platformSubscription(Tenant $tenant, string $product, string $price, array $attributes = []): Subscription
{
    return asTenant($tenant, function () use ($product, $price, $attributes): Subscription {
        $subscription = Subscription::create(array_merge([
            'type' => 'default', 'stripe_id' => 'sub_'.uniqid(), 'stripe_status' => 'active', 'stripe_price' => $price,
        ], $attributes));
        $subscription->items()->create(['stripe_id' => 'si_'.uniqid(), 'stripe_product' => $product, 'stripe_price' => $price, 'quantity' => 1]);

        return $subscription;
    });
}

/**
 * @return array<string, mixed>
 */
function stripePrice(string $id, int $amount, string $interval): array
{
    return ['id' => $id, 'object' => 'price', 'unit_amount' => $amount, 'currency' => 'usd', 'recurring' => ['interval' => $interval, 'interval_count' => 1]];
}

it('is a 404 for everyone but Super Admins', function (string $url) {
    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs($this->owner)->get($url)->assertNotFound();
    $this->actingAs($this->admin)->get($url)->assertOk();
})->with([
    'overview' => 'http://amanah.test/admin',
    'charities' => 'http://amanah.test/admin/charities',
    'charity' => fn () => 'http://amanah.test/admin/charities/'.Tenant::query()->value('id'),
    'system health' => 'http://amanah.test/admin/health',
    'admin activity' => 'http://amanah.test/admin/activity',
]);

it('sends a Super Admin to the panel after login', function () {
    expect($this->admin->homeUrl())->toBe(route('admin.overview'));
});

it('counts MRR from the prices charities really pay', function () {
    $stripe = fakeStripe([
        'get /v1/prices/price_starter_m' => stripePrice('price_starter_m', 1900, 'month'),
        'get /v1/prices/price_pro_y_old' => stripePrice('price_pro_y_old', 48000, 'year'),
    ]);
    platformSubscription($this->tenant, 'amanah_starter', 'price_starter_m');
    platformSubscription(Tenant::factory()->create(), 'amanah_pro', 'price_pro_y_old', ['stripe_status' => 'past_due']);
    // Not billing: a Stripe trial, and one set to end at the period end.
    platformSubscription(Tenant::factory()->create(), 'amanah_pro', 'price_trial', ['stripe_status' => 'trialing']);
    platformSubscription(Tenant::factory()->create(), 'amanah_pro', 'price_ending', ['ends_at' => now()->addWeek()]);

    $metrics = PlatformMetrics::compute(app(PriceCatalog::class));

    expect($metrics->mrr)->toBe(1900 + 4000)
        ->and($metrics->paying)->toBe(2)
        ->and($metrics->mrrEstimated)->toBeFalse()
        ->and($metrics->currency)->toBe('USD');

    // Stripe prices never change: asked once, then cached.
    PlatformMetrics::compute(app(PriceCatalog::class));
    expect($stripe->count('get /v1/prices/price_starter_m'))->toBe(1);
});

it('falls back to the plan price, marked as estimated, when Stripe cannot be asked', function () {
    fakeStripe(['get /v1/prices/price_gone' => ['status' => 404, 'body' => ['error' => ['type' => 'invalid_request_error', 'message' => 'No such price']]]]);
    platformSubscription($this->tenant, 'amanah_pro', 'price_gone');

    $metrics = PlatformMetrics::compute(app(PriceCatalog::class));

    expect($metrics->mrr)->toBe(4900)->and($metrics->mrrEstimated)->toBeTrue();
});

it('still opens the overview, with an estimated MRR, when no Stripe key is set', function () {
    config(['cashier.secret' => '']); // CI: STRIPE_SECRET= in .env.example
    platformSubscription($this->tenant, 'amanah_pro', 'price_unknown');

    expect(PlatformMetrics::compute(app(PriceCatalog::class)))->mrr->toBe(4900)->mrrEstimated->toBeTrue();
    $this->actingAs($this->admin)->get('http://amanah.test/admin')->assertOk();
});

it('lists past-due subscriptions with the day the charity turns read-only', function () {
    fakeStripe(['get /v1/prices/price_starter_m' => stripePrice('price_starter_m', 1900, 'month')]);
    $this->tenant->forceFill(['past_due_at' => now()->subDays(2)])->save();
    platformSubscription($this->tenant, 'amanah_starter', 'price_starter_m', ['stripe_status' => 'past_due']);

    $this->actingAs($this->admin)->get('http://amanah.test/admin')->assertOk()
        ->assertSee('Past-due subscriptions')
        ->assertSee('Sawt')
        ->assertSee('Read-only on '.now()->addDays(5)->translatedFormat('j M Y'))
        ->assertSee('1 paying charity');
});

it('finds charities by member email and filters by status', function () {
    Tenant::factory()->create(['name' => 'Fajr', 'subdomain' => 'fajr']);
    Tenant::factory()->suspended()->create(['name' => 'Closed', 'subdomain' => 'closed']);
    $this->actingAs($this->admin);

    $snapshot = livewireSnapshot('http://amanah.test/admin/charities');
    $html = livewireUpdate('http://amanah.test', $snapshot, '', ['search' => 'OWNER@sawt'])->assertOk()->json('components.0.effects.html');
    expect($html)->toContain('Sawt')->not->toContain('Fajr');

    $html = livewireUpdate('http://amanah.test', $snapshot, '', ['status' => 'suspended'])->assertOk()->json('components.0.effects.html');
    expect($html)->toContain('Closed')->not->toContain('Fajr');
});

it('suspends a charity: its subdomain closes and the Owners are told why', function () {
    $this->actingAs($this->admin);
    $snapshot = livewireSnapshot('http://amanah.test/admin/charities/'.$this->tenant->id);

    livewireUpdate('http://amanah.test', $snapshot, 'suspend', ['reason' => ''])->assertOk();
    expect($this->tenant->fresh()->status)->toBe(TenantStatus::Active);

    livewireUpdate('http://amanah.test', $snapshot, 'suspend', ['reason' => 'Reported fraudulent campaign.'])->assertOk();

    $tenant = $this->tenant->fresh();
    expect($tenant->status)->toBe(TenantStatus::Suspended)
        ->and($tenant->suspension_reason)->toBe('Reported fraudulent campaign.')
        ->and($tenant->suspended_at)->not->toBeNull();
    Notification::assertSentTo($this->owner, CharitySuspended::class, fn (CharitySuspended $n) => str_contains(
        implode(' ', $n->toMail($this->owner)->introLines), 'Reported fraudulent campaign.'));

    $this->get('http://sawt.amanah.test/')->assertForbidden()->assertSee('This charity is suspended');
    $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')->assertForbidden();
});

it('reactivates a charity and lets billing decide its access again', function (bool $hasPlan, TenantStatus $expected) {
    $tenant = Tenant::factory()->suspended()->state($hasPlan ? [] : ['trial_ends_at' => null])
        ->create(['subdomain' => 'fajr', 'suspended_at' => now(), 'suspension_reason' => 'Check']);
    $owner = addMember($tenant, TenantRole::Owner);
    $this->actingAs($this->admin);

    $snapshot = livewireSnapshot('http://amanah.test/admin/charities/'.$tenant->id);
    livewireUpdate('http://amanah.test', $snapshot, 'reactivate')->assertOk();

    $tenant->refresh();
    expect($tenant->status)->toBe($expected)->and($tenant->suspension_reason)->toBeNull();
    Notification::assertSentTo($owner, CharityReactivated::class);
})->with([
    'on a trial' => [true, TenantStatus::Active],
    'without a plan' => [false, TenantStatus::ReadOnly],
]);

it('refuses panel actions once the user is no longer a Super Admin', function () {
    $this->actingAs($this->admin);
    $snapshot = livewireSnapshot('http://amanah.test/admin/charities/'.$this->tenant->id);

    $this->admin->forceFill(['is_super_admin' => false])->save();
    livewireUpdate('http://amanah.test', $snapshot, 'suspend', ['reason' => 'Trying anyway.'])->assertNotFound();

    expect($this->tenant->fresh()->status)->toBe(TenantStatus::Active);
});

it('does not suspend a charity that never verified its email', function () {
    $pending = Tenant::factory()->pending()->create(['subdomain' => 'new']);
    $this->actingAs($this->admin)->get('http://amanah.test/admin/charities/'.$pending->id)->assertOk()
        ->assertSee('nothing to suspend')->assertDontSee('Suspend charity');
});

it('grants and revokes Super Admin only from the command line', function () {
    $this->artisan('platform:admin', ['email' => 'OWNER@sawt.org'])->assertSuccessful();
    expect($this->owner->fresh()->isSuperAdmin())->toBeTrue();

    $this->artisan('platform:admin', ['email' => 'owner@sawt.org', '--revoke' => true])->assertSuccessful();
    expect($this->owner->fresh()->isSuperAdmin())->toBeFalse();

    $this->artisan('platform:admin', ['email' => 'nobody@example.com'])->assertFailed();

    // Never through mass assignment (e.g. a registration form).
    expect((new User)->fill(['is_super_admin' => true])->is_super_admin)->not->toBeTrue();
});

it('shows the latest entries of the charity activity log, and only its own', function () {
    $sawt = $this->tenant;
    $fajr = Tenant::factory()->create(['name' => 'Fajr', 'subdomain' => 'fajr']);
    $owner = addMember($sawt, TenantRole::Owner, ['name' => 'Huda Owner']);
    $other = addMember($fajr, TenantRole::Owner, ['name' => 'Omar Other']);
    asTenant($sawt, fn () => app(ActivityLog::class)->record(ActivityAction::SiteUpdated, user: $owner));
    asTenant($fajr, fn () => app(ActivityLog::class)->record(ActivityAction::SiteUpdated, user: $other));

    $this->actingAs($this->admin)->get('http://amanah.test/admin/charities/'.$sawt->id)->assertOk()
        ->assertSee('Numbers')
        ->assertSee('Recent charity activity')
        ->assertSee('Huda Owner updated the public site.')
        ->assertDontSee('Omar Other')
        ->assertSee('See the full log');
});
