<?php

/*
| Week 5 acceptance: a published campaign shows on the charity's public page; drafts never do.
*/

use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Tenancy\Models\Tenant;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create([
        'name' => 'Sawt Charity',
        'subdomain' => 'sawt',
        'settings' => ['locale' => 'en', 'currency' => 'SAR', 'primary_color' => '#0f766e'],
    ]);
});

function publicCampaign(Tenant $tenant, string $title, CampaignStatus $status = CampaignStatus::Published, array $attributes = []): Campaign
{
    return asTenant($tenant, function () use ($title, $status, $attributes) {
        $campaign = Campaign::factory()->create(array_merge(['title' => ['ar' => "ar $title", 'en' => $title]], $attributes));
        $campaign->status = $status;
        $campaign->save();

        return $campaign;
    });
}

it('shows published campaigns and nothing else', function () {
    publicCampaign($this->tenant, 'Winter clothes');
    publicCampaign($this->tenant, 'Secret draft', CampaignStatus::Draft);
    publicCampaign($this->tenant, 'Old completed', CampaignStatus::Completed);
    publicCampaign($this->tenant, 'Old archived', CampaignStatus::Archived);

    $this->get('http://sawt.amanah.test/')
        ->assertOk()
        ->assertSee('Sawt Charity')
        ->assertSee('Winter clothes')
        ->assertDontSee('Secret draft')
        ->assertDontSee('Old completed')
        ->assertDontSee('Old archived');
});

it('never shows another charity\'s campaigns', function () {
    publicCampaign(Tenant::factory()->create(['subdomain' => 'fajr']), 'Fajr water wells');

    $this->get('http://sawt.amanah.test/')->assertOk()->assertDontSee('Fajr water wells');
});

it('is open to visitors without an account', function () {
    publicCampaign($this->tenant, 'Winter clothes');

    $this->assertGuest();
    $this->get('http://sawt.amanah.test/')->assertOk()->assertSee('Winter clothes');
});

it('shows progress, amounts and end date', function () {
    $campaign = publicCampaign($this->tenant, 'Winter clothes', attributes: [
        'goal_amount' => 1_000_000,
        'currency' => 'USD',
        'ends_at' => now()->setDate(2027, 3, 15),
    ]);
    $campaign->forceFill(['raised_amount' => 250_000])->save();

    $this->get('http://sawt.amanah.test/')
        ->assertSee('$2,500.00')
        ->assertSee('raised of $10,000.00')
        ->assertSee('aria-valuenow="25"', false)
        ->assertSee('25%')
        ->assertSee('Ends on 15 March 2027');
});

it('lists newest first, the newest one featured', function () {
    publicCampaign($this->tenant, 'Older campaign', attributes: ['created_at' => now()->subWeek()]);
    publicCampaign($this->tenant, 'Newest campaign');

    $this->get('http://sawt.amanah.test/')
        ->assertSeeInOrder(['Newest campaign', 'More campaigns', 'Older campaign']);
});

it('shows a clear message when nothing is published', function () {
    publicCampaign($this->tenant, 'Secret draft', CampaignStatus::Draft);

    $this->get('http://sawt.amanah.test/')
        ->assertOk()
        ->assertSee('No campaigns are open right now')
        ->assertDontSee('Secret draft');
});

it('shows the charity\'s language and Arabic titles', function () {
    $this->tenant->mergeSettings(['locale' => 'ar']);
    publicCampaign($this->tenant, 'Winter clothes');

    $this->get('http://sawt.amanah.test/')
        ->assertSee('<html lang="ar" dir="rtl">', false)
        ->assertSee('ar Winter clothes')
        ->assertSee('حملة واحدة تجمع التبرعات الآن.');
});

it('escapes campaign text', function () {
    publicCampaign($this->tenant, '<script>alert(1)</script>');

    $this->get('http://sawt.amanah.test/')
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;script&gt;', false);
});

describe('readable text on the brand color', function () {
    it('picks dark or white text by contrast', function (string $brand, string $text) {
        $tenant = Tenant::factory()->make(['settings' => ['primary_color' => $brand]]);

        expect($tenant->brandTextColor())->toBe($text);
    })->with([
        'dark green' => ['#0f766e', '#ffffff'],
        'navy' => ['#1e3a8a', '#ffffff'],
        'yellow' => ['#facc15', Tenant::DARK_TEXT_COLOR],
        'light sky' => ['#bae6fd', Tenant::DARK_TEXT_COLOR],
        'white' => ['#ffffff', Tenant::DARK_TEXT_COLOR],
    ]);

    it('prints it as a CSS variable', function () {
        $this->get('http://sawt.amanah.test/')->assertSee('--brand-on-primary: #ffffff', false);
    });
});
