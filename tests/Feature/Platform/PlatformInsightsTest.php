<?php

/*
| FR-24 insights in the admin panel: donations across charities, trial → paid conversion,
| charities waiting for email verification, and the charities CSV export.
*/

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Models\Donation;
use App\Domain\Platform\Enums\AdminActionType;
use App\Domain\Platform\Models\AdminAction;
use App\Domain\Platform\PlatformMetrics;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Livewire\Platform\CharityDetail;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Notification::fake();
    Storage::fake(Donation::RECEIPT_DISK);
    $this->travelTo(Carbon::parse('2026-06-15 12:00', 'UTC'));

    $this->admin = User::factory()->create(['name' => 'Ada Admin', 'locale' => 'en']);
    $this->admin->forceFill(['is_super_admin' => true])->save();

    $this->tenant = Tenant::factory()->create(['name' => 'Sawt', 'subdomain' => 'sawt', 'settings' => ['locale' => 'en', 'currency' => 'SAR']]);
    addMember($this->tenant, TenantRole::Owner, ['email' => 'owner@sawt.org']);
});

it('is a 404 for everyone but Super Admins', function (string $url) {
    $this->actingAs(addMember($this->tenant, TenantRole::Owner))->get($url)->assertNotFound();
    $this->actingAs($this->admin)->get($url)->assertOk();
})->with([
    'donations' => 'http://amanah.test/admin/donations',
    'export' => 'http://amanah.test/admin/charities/export',
]);

describe('donations', function () {
    it('lists gifts to every charity, anonymous donors stay anonymous, and ranks the charities', function () {
        $fajr = Tenant::factory()->create(['name' => 'Fajr', 'subdomain' => 'fajr', 'settings' => ['currency' => 'SAR']]);
        $sawtCampaign = asTenant($this->tenant, fn () => Campaign::factory()->published()->create(['currency' => 'SAR', 'title' => ['ar' => 'شتاء', 'en' => 'Winter clothes']]));
        $fajrCampaign = asTenant($fajr, fn () => Campaign::factory()->published()->create(['currency' => 'SAR']));

        giveTo($this->tenant, $sawtCampaign, 'cs_1', 5_000, 'huda@example.com', paidAt: now()->subDays(2));
        giveTo($fajr, $fajrCampaign, 'cs_2', 90_000, 'omar@example.com', name: 'Omar Secret', paidAt: now()->subDay(), anonymous: true);

        $this->actingAs($this->admin)->get('http://amanah.test/admin/donations')->assertOk()
            ->assertSeeInOrder(['Top charities, last 30 days', 'Fajr', 'Sawt', 'Latest donations'])
            ->assertSee('Anonymous donor')
            ->assertSee('Huda Ali')
            ->assertSee('Winter clothes')
            ->assertDontSee('Omar Secret');
    });
});

describe('trial → paid', function () {
    it('counts verified charities that ever started a subscription, per sign-up month', function () {
        $this->tenant->forceFill(['created_at' => now()->subMonths(2)])->save();
        $paying = Tenant::factory()->create(['subdomain' => 'paying', 'created_at' => now()->subMonths(2)]);
        subscribeTenant($paying);
        $cancelled = Tenant::factory()->create(['subdomain' => 'cancelled', 'created_at' => now()]);
        subscribeTenant($cancelled, attributes: ['stripe_status' => 'canceled', 'ends_at' => now()->subDay()]);
        Tenant::factory()->create(['subdomain' => 'pending', 'status' => TenantStatus::Pending]);

        $conversion = PlatformMetrics::conversion();

        expect($conversion)->toMatchArray(['total' => 3, 'paid' => 2])
            ->and(round($conversion['rate'], 3))->toBe(0.667)
            ->and($conversion['months'])->toHaveCount(6)
            ->and(collect($conversion['months'])->map(fn (array $m) => [$m['month']->format('Y-m'), $m['signups'], $m['paid']])->all())
            ->toBe([['2026-01', 0, 0], ['2026-02', 0, 0], ['2026-03', 0, 0], ['2026-04', 2, 1], ['2026-05', 0, 0], ['2026-06', 1, 1]]);

        $this->actingAs($this->admin)->get('http://amanah.test/admin')->assertSee('Trial → paid')->assertSee('2 of 3 charities started paying');
    });
});

describe('waiting for verification', function () {
    beforeEach(function () {
        $this->pending = Tenant::factory()->create(['name' => 'Newcomer', 'subdomain' => 'newcomer', 'status' => TenantStatus::Pending, 'created_at' => now()->subDays(4)]);
        $this->pendingOwner = addMember($this->pending, TenantRole::Owner, ['email_verified_at' => null]);
    });

    it('lists charities that never verified their email on the overview', function () {
        $this->actingAs($this->admin)->get('http://amanah.test/admin')
            ->assertSee('Waiting for verification')
            ->assertSee('Newcomer')
            ->assertSee('Registered 4 days ago');
    });

    it('resends the verification email to unverified Owners, at most once per 10 minutes', function () {
        $this->actingAs($this->admin);

        Livewire::test(CharityDetail::class, ['tenant' => $this->pending])
            ->assertSee('Resend verification email')
            ->call('resendVerification')->assertSee('sent again to 1 Owner')
            ->call('resendVerification')->assertSee('a few minutes ago');

        Notification::assertSentToTimes($this->pendingOwner, VerifyEmail::class, 1);
        expect(AdminAction::query()->sole())->action->toBe(AdminActionType::VerificationResent);

        $this->travel(11)->minutes();
        Livewire::test(CharityDetail::class, ['tenant' => $this->pending])->call('resendVerification');
        Notification::assertSentToTimes($this->pendingOwner, VerifyEmail::class, 2);
    });

    it('does nothing for a verified charity', function () {
        $this->actingAs($this->admin);

        Livewire::test(CharityDetail::class, ['tenant' => $this->tenant])->assertDontSee('Resend verification email')->call('resendVerification');

        Notification::assertNothingSent();
    });
});

describe('charities CSV export', function () {
    it('downloads the filtered list with Owners, logs it, and guards against spreadsheet formulas', function () {
        Tenant::factory()->create(['name' => '=HYPERLINK("x")', 'subdomain' => 'evil']);
        Tenant::factory()->create(['name' => 'Fajr', 'subdomain' => 'fajr', 'status' => TenantStatus::Suspended]);

        $response = $this->actingAs($this->admin)->get('http://amanah.test/admin/charities/export?status=active')->assertOk();
        $csv = $response->streamedContent();

        expect($response->headers->get('content-disposition'))->toContain('charities-2026-06-15.csv')
            ->and($csv)->toStartWith("\xEF\xBB\xBF")
            ->toContain('Charity,Site,Status,Plan,Members,Owners')
            ->toContain('Sawt,sawt.amanah.test,Active')
            ->toContain('owner@sawt.org')
            ->toContain("'=HYPERLINK")
            ->not->toContain('Fajr')
            ->and(AdminAction::query()->sole())
            ->action->toBe(AdminActionType::CharitiesExported)
            ->properties->toMatchArray(['status' => 'active']);
    });

    it('is offered on the charities page with the current filters', function () {
        $this->actingAs($this->admin)->get('http://amanah.test/admin/charities?status=suspended')
            ->assertSee('http://amanah.test/admin/charities/export?status=suspended', false);
    });
});
