<?php

/*
| Charity dashboard shell: sidebar menu per role, overview numbers, every tenant page inside the shell.
*/

use App\Domain\Accounts\Actions\AcceptInvitation;
use App\Domain\Accounts\Actions\RemoveMember;
use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Accounts\Models\Invitation;
use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Tenancy\Models\Tenant;
use App\Livewire\Tenant\Campaigns;
use Illuminate\Support\Facades\DB;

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

    it('shows accountants the same menu, with what they may not open locked', function () {
        $this->actingAs(addMember($this->tenant, TenantRole::Accountant))->get('http://sawt.amanah.test/dashboard')
            ->assertOk()
            ->assertSee('http://sawt.amanah.test/campaigns')
            // Same items for everyone, but no links to pages they cannot open.
            ->assertSeeInOrder(['Team', 'Payments', 'Billing'])
            ->assertDontSee('http://sawt.amanah.test/team')
            ->assertDontSee('http://sawt.amanah.test/onboarding')
            ->assertDontSee('http://sawt.amanah.test/billing')
            ->assertSee('aria-disabled="true"', false)
            ->assertSee('Owners only')
            ->assertSee('Owners and Admins only')
            ->assertDontSee('New campaign')
            ->assertDontSee('invitations pending')
            ->assertSee('Accountant');
    });

    it('groups the menu and shows the member\'s role', function () {
        $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')
            ->assertSeeInOrder(['Main', 'Overview', 'Campaigns', 'Your charity', 'Site', 'Team'])
            ->assertSee('Quick actions')
            ->assertDontSee('aria-disabled="true"', false)
            ->assertSee('Owner')
            ->assertSee('>OO<', false);
    });

    it('sends the header search to the campaigns list', function () {
        $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')
            ->assertSee('action="http://sawt.amanah.test/campaigns"', false)
            ->assertSee('name="search"', false);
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
            ->and($html)->toContain('1 invitation pending');
    });

    it('lists recent campaigns but not archived ones', function () {
        campaignWithStatus($this->tenant, CampaignStatus::Published, 'Winter clothes');
        campaignWithStatus($this->tenant, CampaignStatus::Archived, 'Old archived');

        $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')
            ->assertSee('Winter clothes')
            ->assertDontSee('Old archived');
    });

    it('lists what needs attention', function () {
        $ended = campaignWithStatus($this->tenant, CampaignStatus::Published, 'Ended appeal');
        $soon = campaignWithStatus($this->tenant, CampaignStatus::Published, 'Ramadan meals');
        asTenant($this->tenant, function () use ($ended, $soon) {
            $ended->forceFill(['ends_at' => now()->subDay()])->save();
            $soon->forceFill(['ends_at' => now()->addDays(3)])->save();
            Invitation::create(['email' => 'old@example.com', 'role' => TenantRole::Accountant, 'expires_at' => now()->subDay()]);
        });

        $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')
            ->assertSee('“Ended appeal” has ended')
            ->assertSee('“Ramadan meals” ends soon')
            ->assertSee('1 ends this week')
            ->assertSee('1 invitation has expired')
            ->assertSee('Your public site is still plain');
    });

    it('nudges a charity with only drafts to publish', function () {
        campaignWithStatus($this->tenant, CampaignStatus::Draft);

        $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')->assertSee('You have 1 draft waiting');
    });

    it('is all clear when nothing needs attention', function () {
        $this->tenant->mergeSettings(['site' => ['headline' => ['ar' => 'أ', 'en' => 'A']]]);
        $this->tenant->forceFill(['stripe_account_id' => 'acct_sawt', 'stripe_charges_enabled' => true])->save();

        $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')->assertSee('All clear.');
    });

    it('shows accountants no alerts they cannot act on', function () {
        $ended = campaignWithStatus($this->tenant, CampaignStatus::Published, 'Ended appeal');
        asTenant($this->tenant, fn () => $ended->forceFill(['ends_at' => now()->subDay()])->save());

        $this->actingAs(addMember($this->tenant, TenantRole::Accountant))->get('http://sawt.amanah.test/dashboard')
            ->assertDontSee('has ended')
            ->assertDontSee('Your public site is still plain')
            ->assertSee('All clear.');
    });

    it('invites managers to create a first campaign', function () {
        $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')
            ->assertSee('No campaigns yet')
            ->assertSee('http://sawt.amanah.test/campaigns/create');
    });
});

describe('campaign search', function () {
    beforeEach(function () {
        asTenant($this->tenant, fn () => Campaign::factory()->create(['title' => ['ar' => 'كسوة الشتاء', 'en' => 'Winter clothes']]));
        asTenant($this->tenant, fn () => Campaign::factory()->create(['title' => ['ar' => 'إفطار صائم', 'en' => 'Ramadan meals']]));
    });

    it('finds campaigns by a word in either language', function (string $search) {
        $this->actingAs($this->owner)->get('http://sawt.amanah.test/campaigns?search='.urlencode($search))
            ->assertOk()
            ->assertSee('1 campaign matches')
            ->assertSee('Winter clothes')
            ->assertDontSee('Ramadan meals');
    })->with(['winter', 'الشتاء']);

    it('says so when nothing matches, and clears the search', function () {
        $this->actingAs($this->owner);

        livewireAsTenant($this->tenant, Campaigns::class, ['search' => 'zakat'])
            ->assertSee('No campaigns match your search')
            ->call('clearSearch')
            ->assertSee('Winter clothes')
            ->assertSee('Ramadan meals');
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

describe('membership checks (NFR-02)', function () {
    it('asks the database once per request whether the user belongs to the charity', function () {
        DB::enableQueryLog();

        $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')->assertOk();

        $membershipQueries = collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'select exists') && str_contains($query['query'], 'tenant_user'));
        expect($membershipQueries)->toHaveCount(1);
    });

    it('notices at once when a member is removed or added', function () {
        $admin = addMember($this->tenant, TenantRole::Admin);
        expect($admin->isMemberOf($this->tenant))->toBeTrue();

        app(RemoveMember::class)->handle($this->tenant, $admin);
        expect($admin->isMemberOf($this->tenant))->toBeFalse();

        $other = Tenant::factory()->create(['subdomain' => 'fajr']);
        expect($this->owner->isMemberOf($other))->toBeFalse();
        $invitation = asTenant($other, fn () => Invitation::create(['email' => $this->owner->email, 'role' => TenantRole::Admin, 'expires_at' => now()->addDay()]));
        app(AcceptInvitation::class)->handle($invitation, $this->owner);
        expect($this->owner->isMemberOf($other))->toBeTrue();
    });
});
