<?php

/*
| The trust section of the public home page: all-time totals from recorded donations (shown only once
| there are gifts), how giving works, and trust signs (registration number when the charity set one).
*/

use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Models\Donation;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\SiteContent;
use App\Support\Money;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(Donation::RECEIPT_DISK);
    Notification::fake();

    $this->tenant = Tenant::factory()->create([
        'name' => 'Sawt Charity',
        'subdomain' => 'sawt',
        'settings' => ['locale' => 'en', 'currency' => 'SAR', 'site' => ['registration_number' => 'RC-1234']],
    ]);
    $this->campaign = asTenant($this->tenant, fn () => Campaign::factory()->published()->create(['currency' => 'SAR']));
});

it('shows the real all-time totals, the steps and the trust signs', function () {
    giveTo($this->tenant, $this->campaign, 'cs_1', 10_000, 'huda@example.com');
    giveTo($this->tenant, $this->campaign, 'cs_2', 2_500, 'huda@example.com');
    giveTo($this->tenant, $this->campaign, 'cs_3', 5_000, 'omar@example.com');
    asTenant($this->tenant, fn () => $this->campaign->transitionTo(CampaignStatus::Completed));

    $this->get('http://sawt.amanah.test/')->assertOk()
        ->assertSee('Giving to Sawt Charity')
        ->assertSeeInOrder(['Raised so far', e(Money::format(17_500, 'SAR')), 'Donors', '2', 'Campaigns completed', '1'], false)
        ->assertSeeInOrder(['Choose a campaign', 'Give securely', 'Get your receipt'])
        ->assertSee('Registered charity: RC-1234')
        ->assertSee('Secure payments by Stripe');
});

it('leaves the totals out until the first gift, and the registration sign when none is set', function () {
    $this->tenant->update(['settings' => ['locale' => 'en', 'currency' => 'SAR']]);

    $this->get('http://sawt.amanah.test/')->assertOk()
        ->assertSee('How your donation works')
        ->assertDontSee('Raised so far')
        ->assertDontSee('Registered charity');
});

it('puts a section added later at its default place in an order the charity saved before', function () {
    $site = SiteContent::fromSettings(['site' => ['sections' => [
        ['key' => 'contact', 'visible' => true],
        ['key' => 'about', 'visible' => false],
        ['key' => 'impact', 'visible' => true],
        ['key' => 'campaigns', 'visible' => true],
    ]]]);

    expect(array_column($site->sections(), 'key'))->toBe(['trust', 'contact', 'about', 'impact', 'faq', 'campaigns'])
        ->and($site->visibleSections())->toBe(['trust', 'contact', 'impact', 'faq', 'campaigns']);
});
