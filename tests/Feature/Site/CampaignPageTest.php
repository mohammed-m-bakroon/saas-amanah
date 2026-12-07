<?php

/*
| The public campaign page (/donate/{campaign}): story, live money panel, recent donors (anonymous stays
| anonymous), share links, and completed campaigns kept visible without the form.
*/

use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Models\Donation;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(Donation::RECEIPT_DISK);
    Notification::fake();
    $this->travelTo(Carbon::parse('2026-03-10 12:00', 'UTC'));

    $this->tenant = Tenant::factory()->create(['name' => 'Sawt Charity', 'subdomain' => 'sawt', 'settings' => ['locale' => 'en']]);
    $this->tenant->forceFill(['stripe_account_id' => 'acct_sawt', 'stripe_details_submitted' => true, 'stripe_charges_enabled' => true])->save();
    $this->campaign = asTenant($this->tenant, fn () => Campaign::factory()->published()->create([
        'title' => ['ar' => 'إفطار صائم', 'en' => 'Ramadan meals'],
        'goal_amount' => 1_000_000,
        'currency' => 'SAR',
        'ends_at' => Carbon::parse('2026-03-20 18:00', 'UTC'),
    ]));
    $this->page = 'http://sawt.amanah.test/donate/'.$this->campaign->id;
});

it('shows the story, days left, gifts and share links', function () {
    giveTo($this->tenant, $this->campaign, 'cs_1', 10_000, 'huda@example.com');

    $this->get($this->page)->assertOk()
        ->assertSee('Ramadan meals')
        ->assertSee('A campaign by Sawt Charity')
        ->assertSee('10 days left')
        ->assertSee('About this campaign')
        ->assertSee('https://wa.me/?text='.rawurlencode('Ramadan meals '.$this->page), false)
        ->assertSee('https://www.facebook.com/sharer/sharer.php?u='.rawurlencode($this->page), false)
        ->assertSee('Copy link')
        ->assertSee('href="#donate"', false);
});

it('lists recent donors by their public name, newest first, never naming anonymous donors', function () {
    giveTo($this->tenant, $this->campaign, 'cs_1', 10_000, 'huda@example.com', 'Huda Ali', paidAt: now()->subDays(2));
    giveTo($this->tenant, $this->campaign, 'cs_2', 5_000, 'secret@example.com', 'Secret Person', paidAt: now()->subHour(), anonymous: true);

    $this->get($this->page)->assertOk()
        ->assertSee('Recent donors')
        ->assertSeeInOrder(['Anonymous donor', e(Money::format(5_000, 'SAR')), 'Huda Ali', e(Money::format(10_000, 'SAR'))], false)
        ->assertDontSee('Secret Person')
        ->assertDontSee('secret@example.com');
});

it('keeps completed campaigns visible without the form, and still hides drafts', function () {
    giveTo($this->tenant, $this->campaign, 'cs_1', 10_000, 'huda@example.com');
    asTenant($this->tenant, fn () => $this->campaign->transitionTo(CampaignStatus::Completed));
    $draft = asTenant($this->tenant, fn () => Campaign::factory()->create());

    $this->get($this->page)->assertOk()
        ->assertSee('Completed')
        ->assertSee('This campaign has ended. Thank you to everyone who gave.')
        ->assertSee('Huda Ali')
        ->assertDontSee('name="custom_amount"', false)
        ->assertDontSee('href="#donate"', false);

    $this->post($this->page, ['amount' => 100, 'frequency' => 'once'])->assertNotFound();
    $this->get('http://sawt.amanah.test/donate/'.$draft->id)->assertNotFound();
});
