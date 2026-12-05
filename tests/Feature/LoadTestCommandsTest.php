<?php

/*
| NFR-02 (Week 8): load-test data and the k6 login cookie.
*/

use App\Console\Commands\LoadTestCookie;
use App\Console\Commands\LoadTestSeed;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Models\Donation;
use App\Domain\Donors\Models\Donor;
use App\Domain\Reporting\Models\DailySummary;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

it('creates charities with donations and the totals the dashboards read, then removes them', function () {
    $sawt = Tenant::factory()->create(['subdomain' => 'sawt']);

    $this->artisan('loadtest:seed', ['--charities' => 2, '--donations' => 300])->assertSuccessful();

    $load = Tenant::query()->where('subdomain', 'like', 'load-%')->orderBy('subdomain')->get();
    expect($load->pluck('subdomain')->all())->toBe(['load-01', 'load-02']);

    asTenant($load[0], function () {
        $total = (int) Donation::query()->sum('amount');

        expect(Donation::query()->count())->toBe(150)
            ->and((int) Campaign::query()->sum('raised_amount'))->toBe($total)
            ->and((int) DailySummary::query()->sum('amount_total'))->toBe($total)
            ->and((int) DailySummary::query()->sum('donations_count'))->toBe(150)
            ->and((int) Donor::query()->sum('donations_count'))->toBe(150);
    });

    $owner = User::query()->where('email', LoadTestSeed::OWNER_EMAIL)->sole();
    expect($owner->isMemberOf($load[0]))->toBeTrue()->and($owner->hasVerifiedEmail())->toBeTrue();

    // Running it again replaces the data instead of adding to it; --clean removes it all.
    $this->artisan('loadtest:seed', ['--charities' => 1, '--donations' => 10])->assertSuccessful();
    expect(Tenant::query()->where('subdomain', 'like', 'load-%')->count())->toBe(1);

    $this->artisan('loadtest:seed', ['--clean' => true])->assertSuccessful();
    expect(Tenant::query()->pluck('subdomain')->all())->toBe(['sawt'])
        ->and(Donation::withoutTenancy()->count())->toBe(0)
        ->and(User::query()->where('email', LoadTestSeed::OWNER_EMAIL)->exists())->toBeFalse();
});

it('saves a session cookie that opens the load-test dashboard', function () {
    Storage::fake('local');
    $this->artisan('loadtest:seed', ['--charities' => 1, '--donations' => 20])->assertSuccessful();

    $this->artisan('loadtest:cookie')->assertSuccessful();

    [$name, $value] = explode('=', Storage::disk('local')->get(LoadTestCookie::FILE), 2);
    expect($name)->toBe(config('session.cookie'));

    // Only the cookie may log the request in. The value is already encrypted, as a browser sends it back.
    app('session.store')->flush();
    auth()->forgetGuards();
    $this->get('http://load-01.amanah.test/dashboard')->assertRedirect();
    $this->withUnencryptedCookie($name, $value)->get('http://load-01.amanah.test/dashboard')->assertOk()->assertSee('Load test 01');
    $this->assertAuthenticatedAs(User::query()->where('email', LoadTestSeed::OWNER_EMAIL)->sole());
});

it('refuses to run in production', function (string $command) {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan($command)->assertFailed();
    expect(Tenant::query()->count())->toBe(0);
})->with(['loadtest:seed', 'loadtest:cookie']);

it('asks for the seed before making a cookie', function () {
    $this->artisan('loadtest:cookie')->assertFailed()->expectsOutputToContain('loadtest:seed');
});
