<?php

/*
| Charity dashboard shell: sidebar menu per role, overview numbers, every tenant page inside the shell.
*/

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Accounts\Models\Invitation;
use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Tenancy\Models\Tenant;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['name' => 'Sawt Charity', 'subdomain' => 'sawt', 'settings' => ['locale' => 'en']]);
    $this->owner = addMember($this->tenant, TenantRole::Owner, ['name' => 'Olivia Owner']);
});

function campaignWithStatus(Tenant $tenant, CampaignStatus $status, string $title = 'A campaign'): Campaign
{
    return asTenant($tenant, function () use ($status, $title) {
        $campaign = Campaign::factory()->create(['title' => ['ar' => $title, 'en' => $title]]);
        $campaign->status = $status;
        $campaign->save();

        return $campaign;
    });
}

describe('sidebar', function () {
    it('shows managers the full menu', function () {
        $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')
            ->assertOk()
            ->assertSee('Main menu')
            ->assertSee('http://sawt.amanah.test/campaigns')
            ->assertSee('http://sawt.amanah.test/team')
            ->assertSee('http://sawt.amanah.test/onboarding')
            ->assertSee('View public site')
            ->assertSee('Olivia Owner');
    });

    it('shows accountants only what they may open', function () {
        $this->actingAs(addMember($this->tenant, TenantRole::Accountant))->get('http://sawt.amanah.test/dashboard')
            ->assertOk()
            ->assertSee('http://sawt.amanah.test/campaigns')
            ->assertDontSee('http://sawt.amanah.test/team')
            ->assertDontSee('http://sawt.amanah.test/onboarding')
            ->assertDontSee('New campaign')
            ->assertDontSee('Pending invitations');
    });

    it('marks the current page', function () {
        $html = $this->actingAs($this->owner)->get('http://sawt.amanah.test/campaigns')->getContent();

        expect($html)->toMatch('#href="http://sawt\.amanah\.test/campaigns"\s+aria-current="page"#')
            ->not->toMatch('#href="http://sawt\.amanah\.test/dashboard"\s+aria-current="page"#');
    });

    it('wraps every dashboard page in the shell', function (string $path) {
        $this->actingAs($this->owner)->get("http://sawt.amanah.test/$path")
            ->assertOk()
            ->assertSee('data-sidebar', false)
            ->assertSee('aria-controls="sidebar"', false);
    })->with(['dashboard', 'campaigns', 'campaigns/create', 'team', 'onboarding']);

    it('is in Arabic for Arabic users', function () {
        $this->actingAs(addMember($this->tenant, TenantRole::Admin, ['locale' => 'ar']))
            ->get('http://sawt.amanah.test/dashboard')
            ->assertSee('<html lang="ar" dir="rtl">', false)
            ->assertSee('نظرة عامة')
            ->assertSee('القائمة الرئيسية');
    });
});

describe('overview', function () {
    it('counts this charity\'s campaigns, members and pending invitations', function () {
        campaignWithStatus($this->tenant, CampaignStatus::Published);
        campaignWithStatus($this->tenant, CampaignStatus::Published);
        campaignWithStatus($this->tenant, CampaignStatus::Draft);
        campaignWithStatus($this->tenant, CampaignStatus::Archived);
        addMember($this->tenant, TenantRole::Admin);
        asTenant($this->tenant, fn () => Invitation::create(['email' => 'new@example.com', 'role' => TenantRole::Accountant, 'expires_at' => now()->addDay()]));
        asTenant($this->tenant, fn () => Invitation::create(['email' => 'old@example.com', 'role' => TenantRole::Accountant, 'expires_at' => now()->subDay()]));

        // Another charity's data never counts.
        $other = Tenant::factory()->create(['subdomain' => 'other']);
        campaignWithStatus($other, CampaignStatus::Published);

        $html = $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')->assertOk()->getContent();

        expect(statFrom($html, 'Published campaigns'))->toBe('2')
            ->and(statFrom($html, 'Drafts'))->toBe('1')
            ->and(statFrom($html, 'Team members'))->toBe('2')
            ->and(statFrom($html, 'Pending invitations'))->toBe('1');
    });

    it('lists recent campaigns but not archived ones', function () {
        campaignWithStatus($this->tenant, CampaignStatus::Published, 'Winter clothes');
        campaignWithStatus($this->tenant, CampaignStatus::Archived, 'Old archived');

        $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')
            ->assertSee('Winter clothes')
            ->assertDontSee('Old archived');
    });

    it('invites managers to create a first campaign', function () {
        $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')
            ->assertSee('No campaigns yet')
            ->assertSee('http://sawt.amanah.test/campaigns/create');
    });
});

/**
 * The number shown under a stat label on the overview page.
 */
function statFrom(string $html, string $label): ?string
{
    $pattern = '#<dt[^>]*>\s*'.preg_quote($label, '#').'\s*</dt>\s*<dd[^>]*>\s*([^<]+?)\s*</dd>#';

    return preg_match($pattern, $html, $match) === 1 ? $match[1] : null;
}
