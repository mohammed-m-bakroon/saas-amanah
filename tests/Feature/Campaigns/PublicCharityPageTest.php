<?php

/*
| Week 5 acceptance: a published campaign shows on the charity's public page; drafts never do.
*/

use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Models\Donation;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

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
        ->assertDontSee('Old archived')
        // Completed campaigns are listed apart, as what the charity achieved (no donation form).
        ->assertSeeInOrder(['Winter clothes', 'Completed campaigns', 'Old completed']);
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

it('features the newest campaign in the hero and lists all newest first', function () {
    publicCampaign($this->tenant, 'Older title', attributes: ['created_at' => now()->subWeek()]);
    publicCampaign($this->tenant, 'Newest title');

    $this->get('http://sawt.amanah.test/')
        // Hero card first, then the list.
        ->assertSeeInOrder(['id="featured-campaign"', 'Newest title', 'Our campaigns', 'Newest title', 'Older title'], false)
        ->assertSee('See all campaigns');
});

it('shows the latest gifts, anonymous donors without their name', function () {
    Storage::fake(Donation::RECEIPT_DISK);
    Notification::fake();
    $campaign = publicCampaign($this->tenant, 'Winter clothes');
    giveTo($this->tenant, $campaign, 'cs_1', 5_000, 'sara@example.com', 'Sara Ali', now()->subHour());
    giveTo($this->tenant, $campaign, 'cs_2', 7_500, 'hidden@example.com', 'Hidden Person', anonymous: true);

    $this->get('http://sawt.amanah.test/')
        ->assertSee('Recent gifts')
        ->assertSeeInOrder(['Anonymous donor', 'Sara Ali'])
        ->assertDontSee('Hidden Person');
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

describe('site content', function () {
    beforeEach(function () {
        $this->tenant->mergeSettings(['site' => [
            'cover_path' => 'tenants/1/site/cover.jpg',
            'headline' => ['ar' => 'كسوة لكل أسرة', 'en' => 'Warm clothes for every family'],
            'intro' => ['ar' => 'مقدمة', 'en' => 'We help families in winter.'],
            'about' => ['ar' => 'عن الجمعية', 'en' => "Founded in 2010.\nRun by volunteers."],
            'stats' => [['value' => '1,200', 'label' => ['ar' => 'أسرة', 'en' => 'families helped']]],
            'phone' => '+966 11 123 4567',
            'whatsapp' => '966501234567',
            'email' => 'info@sawt.org',
            'social' => ['instagram' => 'https://www.instagram.com/sawt'],
        ]]);
    });

    it('shows the cover, headline, about, numbers and contact', function () {
        publicCampaign($this->tenant, 'Winter clothes');

        $this->get('http://sawt.amanah.test/')
            ->assertOk()
            ->assertSee('tenants/1/site/cover.jpg')
            ->assertSee('<h1 class="text-4xl font-black leading-tight tracking-tight sm:text-6xl sm:leading-none">Warm clothes for every family</h1>', false)
            ->assertSee('We help families in winter.')
            ->assertSee('href="#campaigns"', false)
            ->assertSee("Founded in 2010.\nRun by volunteers.")
            ->assertSee('1,200')
            ->assertSee('families helped')
            ->assertSee('https://wa.me/966501234567')
            ->assertSee('tel:+966111234567', false)
            ->assertSee('mailto:info@sawt.org', false)
            ->assertSee('https://www.instagram.com/sawt');
    });

    it('follows the charity\'s section order and hides switched-off sections', function () {
        publicCampaign($this->tenant, 'Winter clothes');
        $settings = $this->tenant->settings;
        $settings['site']['sections'] = [
            ['key' => 'contact', 'visible' => true],
            ['key' => 'campaigns', 'visible' => true],
            ['key' => 'about', 'visible' => false],
            ['key' => 'impact', 'visible' => true],
        ];
        $this->tenant->update(['settings' => $settings]);

        $this->get('http://sawt.amanah.test/')
            ->assertSeeInOrder(['Contact us', 'Our campaigns', 'families helped'])
            ->assertDontSee('Founded in 2010.');
    });

    it('falls back to the green band and the charity name without a cover or headline', function () {
        $this->tenant->update(['settings' => ['locale' => 'en']]);

        $this->get('http://sawt.amanah.test/')
            ->assertSee('<h1 class="text-4xl font-black leading-tight tracking-tight sm:text-6xl sm:leading-none">Sawt Charity</h1>', false)
            ->assertSee('site-pattern bg-site-deep', false)
            ->assertDontSee('Contact us')
            ->assertDontSee('About Sawt Charity')
            ->assertDontSee('href="#campaigns"', false);
    });

    it('escapes site texts', function () {
        $settings = $this->tenant->settings;
        $settings['site']['about'] = ['ar' => 'x', 'en' => '<img src=x onerror=alert(1)>'];
        $this->tenant->update(['settings' => $settings]);

        $this->get('http://sawt.amanah.test/')
            ->assertDontSee('<img src=x onerror=alert(1)>', false)
            ->assertSee('&lt;img src=x onerror=alert(1)&gt;', false);
    });
});

describe('one look for every charity', function () {
    it('ignores colors a charity saved before the shared look', function () {
        $this->tenant->update(['settings' => ['locale' => 'en', 'primary_color' => '#ff00ff', 'secondary_color' => '#00ff00']]);

        $this->get('http://sawt.amanah.test/')->assertOk()
            ->assertDontSee('#ff00ff', false)
            ->assertDontSee('--brand-', false)
            ->assertSee('bg-site-deep', false);
    });
});
