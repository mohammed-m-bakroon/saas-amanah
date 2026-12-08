<?php

/*
| Week 8: the public demo charity. `demo:seed` builds it with realistic data, visitors open its
| dashboard from the login page without an account, and nothing can be changed there.
*/

use App\Domain\Accounts\Models\Invitation;
use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Models\Donation;
use App\Domain\Platform\DemoCharity;
use App\Domain\Platform\PlatformMetrics;
use App\Domain\Platform\PriceCatalog;
use App\Domain\Reporting\Models\DailySummary;
use App\Domain\Tenancy\Models\Tenant;
use App\Livewire\Auth\Login;
use App\Models\User;
use Livewire\Livewire;

function demoCharity(): Tenant
{
    return Tenant::query()->where('subdomain', 'demo')->firstOrFail();
}

/**
 * @return array{campaigns: int, donations: int, raised: int, monthly: int}
 */
function demoNumbers(): array
{
    return asTenant(demoCharity(), fn (): array => [
        'campaigns' => Campaign::query()->count(),
        'donations' => Donation::query()->count(),
        'raised' => (int) Donation::query()->sum('amount'),
        'monthly' => Donation::query()->whereNotNull('recurring_donation_id')->count(),
    ]);
}

it('builds a demo charity with a team, campaigns, gifts and stored totals', function () {
    $this->artisan('demo:seed')->assertSuccessful();

    $tenant = demoCharity();
    expect($tenant->isDemo())->toBeTrue()
        ->and($tenant->isOnboarded())->toBeTrue()
        ->and(asTenant($tenant, fn () => $tenant->currentPlan()))->not->toBeNull()
        ->and($tenant->users()->count())->toBe(3)
        ->and(DemoCharity::owner($tenant))->not->toBeNull();

    asTenant($tenant, function () {
        expect(Campaign::query()->where('status', CampaignStatus::Published)->count())->toBe(3)
            ->and(Campaign::query()->where('status', CampaignStatus::Completed)->count())->toBe(1)
            ->and(Campaign::query()->where('status', CampaignStatus::Draft)->count())->toBe(1)
            ->and(Donation::query()->whereNotNull('recurring_donation_id')->exists())->toBeTrue()
            ->and(Invitation::query()->count())->toBe(1);

        // The stored totals match the gifts, like RecordDonation keeps them.
        foreach (Campaign::query()->get() as $campaign) {
            expect($campaign->raised_amount)->toBe((int) Donation::query()->where('campaign_id', $campaign->id)->sum('amount'));
        }
        expect((int) DailySummary::query()->sum('amount_total'))->toBe((int) Donation::query()->sum('amount'));
    });

    $this->get('http://demo.amanah.test/')->assertOk()->assertSee('Al-Noor Community Aid');
});

it('rebuilds the same charity with the same numbers when run again', function () {
    $this->artisan('demo:seed')->assertSuccessful();
    $id = demoCharity()->id;
    $first = demoNumbers();

    $this->artisan('demo:seed --refresh')->assertSuccessful();

    expect(demoCharity()->id)->toBe($id)
        ->and(demoNumbers())->toBe($first)
        ->and(User::query()->where('email', 'like', 'demo-%@example.com')->count())->toBe(3);
});

it('creates nothing on the daily refresh when there is no demo charity', function () {
    $this->artisan('demo:seed --refresh')->assertSuccessful();

    expect(Tenant::query()->where('subdomain', 'demo')->exists())->toBeFalse();
});

it('offers the demo on the login page only once it exists', function () {
    $this->get('http://amanah.test/login')->assertOk()->assertDontSee('Try the demo');

    $this->artisan('demo:seed')->assertSuccessful();

    $this->get('http://amanah.test/login')->assertOk()->assertSee('Try the demo');
});

it('opens the demo dashboard as its Owner without a password', function () {
    $this->artisan('demo:seed')->assertSuccessful();

    Livewire::test(Login::class)->call('enterDemo')->assertRedirect('http://demo.amanah.test/dashboard');

    $this->assertAuthenticatedAs(User::query()->where('email', DemoCharity::OWNER_EMAIL)->firstOrFail());
    $this->get('http://demo.amanah.test/dashboard')->assertOk()->assertSee('You are exploring a demo charity.');
});

it('refuses every change in the demo dashboard but lets visitors search', function () {
    $this->artisan('demo:seed')->assertSuccessful();
    $draft = asTenant(demoCharity(), fn () => Campaign::query()->where('status', CampaignStatus::Draft)->firstOrFail());
    $this->actingAs(User::query()->where('email', DemoCharity::OWNER_EMAIL)->firstOrFail());

    $campaigns = livewireSnapshot('http://demo.amanah.test/campaigns');
    livewireUpdate('http://demo.amanah.test', $campaigns, 'publish', params: [$draft->id])->assertStatus(423);
    livewireUpdate('http://demo.amanah.test', $campaigns, 'clearSearch')->assertOk();

    $donors = livewireSnapshot('http://demo.amanah.test/donors');
    livewireUpdate('http://demo.amanah.test', $donors, 'export')->assertStatus(423);

    expect(asTenant(demoCharity(), fn () => $draft->fresh()->status))->toBe(CampaignStatus::Draft);
});

it('shows the donation form but takes no money', function () {
    $this->artisan('demo:seed')->assertSuccessful();
    $campaign = asTenant(demoCharity(), fn () => Campaign::query()->where('status', CampaignStatus::Published)->firstOrFail());
    $before = demoNumbers()['donations'];

    submitHtmlForm("http://demo.amanah.test/donate/{$campaign->id}", ['amount' => '50'])
        ->assertRedirect("http://demo.amanah.test/donate/{$campaign->id}")
        ->assertSessionHasErrors(['donation' => 'This is a demo charity, so no real donations are taken.']);

    expect(demoNumbers()['donations'])->toBe($before);
});

it('leaves the demo charity out of the platform numbers', function () {
    $this->artisan('demo:seed')->assertSuccessful();
    Tenant::factory()->create(['name' => 'Fajr', 'subdomain' => 'fajr']);

    $metrics = PlatformMetrics::compute(app(PriceCatalog::class));

    expect($metrics->charityCount)->toBe(1)
        ->and($metrics->newCharities)->toBe(1)
        ->and($metrics->onTrial)->toBe(1)
        ->and(PlatformMetrics::donationTotals())->toBe([])
        ->and(PlatformMetrics::conversion()['total'])->toBe(1)
        ->and(PlatformMetrics::trialsEndingSoon(400)->pluck('subdomain')->all())->toBe(['fajr']);
});

it('marks the demo charity in the admin panel and hides its gifts there', function () {
    $this->artisan('demo:seed')->assertSuccessful();
    $admin = User::factory()->create(['locale' => 'en']);
    $admin->forceFill(['is_super_admin' => true])->save();
    $this->actingAs($admin);

    $this->get('http://amanah.test/admin/charities')->assertOk()->assertSeeInOrder(['Al-Noor Community Aid', 'Demo']);
    $this->get('http://amanah.test/admin/charities/'.demoCharity()->id)->assertOk()->assertSee('Demo');
    $this->get('http://amanah.test/admin/donations')->assertOk()->assertDontSee('Al-Noor Community Aid');
});
