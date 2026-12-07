<?php

/*
| Link previews (Open Graph / X cards), Google structured data and the sitemap of a charity's public site.
*/

use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Tenancy\Models\Tenant;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create([
        'name' => 'Sawt Charity',
        'subdomain' => 'sawt',
        'settings' => ['locale' => 'en', 'site' => [
            'intro' => ['en' => 'Warm clothes </script><script>alert(1)</script>', 'ar' => 'كسوة'],
            'email' => 'info@sawt.org',
            'social' => ['instagram' => 'https://www.instagram.com/sawt'],
        ]],
    ]);
});

it('gives the home page a link preview and Google organization data, with stored text kept inside the script', function () {
    $html = $this->get('http://sawt.amanah.test/')->assertOk()
        ->assertSee('<link rel="canonical" href="http://sawt.amanah.test">', false)
        ->assertSee('<meta property="og:site_name" content="Sawt Charity">', false)
        ->assertSee('<meta property="og:type" content="website">', false)
        ->getContent();

    preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $match);
    $schema = json_decode($match[1] ?? '', true);

    expect($schema)->toMatchArray([
        '@type' => 'NGO',
        'name' => 'Sawt Charity',
        'url' => 'http://sawt.amanah.test/',
        'email' => 'info@sawt.org',
        'sameAs' => ['https://www.instagram.com/sawt'],
        'description' => 'Warm clothes </script><script>alert(1)</script>',
    ])->and($html)->not->toContain('<script>alert(1)</script>');
});

it('previews a campaign with its own title and photo', function () {
    $campaign = asTenant($this->tenant, fn () => Campaign::factory()->published()->create([
        'title' => ['ar' => 'إفطار', 'en' => 'Ramadan meals'],
        'image_path' => 'tenants/1/campaigns/meals.jpg',
    ]));

    $this->get('http://sawt.amanah.test/donate/'.$campaign->id)->assertOk()
        ->assertSee('<meta property="og:title" content="Ramadan meals · Sawt Charity">', false)
        ->assertSee('<meta property="og:type" content="article">', false)
        ->assertSee('<meta property="og:image" content="'.$campaign->imageUrl().'">', false)
        ->assertSee('<meta name="twitter:card" content="summary_large_image">', false);
});

it('lists the home page and public campaigns in the sitemap, never drafts, archived or other charities', function () {
    $make = fn (Tenant $tenant, CampaignStatus $status) => asTenant($tenant, function () use ($status) {
        $campaign = Campaign::factory()->create();
        $campaign->forceFill(['status' => $status])->save();

        return $campaign;
    });
    $open = $make($this->tenant, CampaignStatus::Published);
    $done = $make($this->tenant, CampaignStatus::Completed);
    $draft = $make($this->tenant, CampaignStatus::Draft);
    $archived = $make($this->tenant, CampaignStatus::Archived);
    $foreign = $make(Tenant::factory()->create(['subdomain' => 'fajr']), CampaignStatus::Published);

    $this->get('http://sawt.amanah.test/sitemap.xml')->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertSee('<loc>http://sawt.amanah.test/</loc>', false)
        ->assertSee('<loc>http://sawt.amanah.test/donate/'.$open->id.'</loc>', false)
        ->assertSee('<loc>http://sawt.amanah.test/donate/'.$done->id.'</loc>', false)
        ->assertDontSee('/donate/'.$draft->id.'<', false)
        ->assertDontSee('/donate/'.$archived->id.'<', false)
        ->assertDontSee('/donate/'.$foreign->id.'<', false);
});
