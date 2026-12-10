<?php

/*
| Peer-to-peer fundraising, part 2: the charity's side. Owners and Admins switch supporter pages on per campaign
| (plan feature peer_to_peer), see every page of a campaign and approve / hide / show again / close it. Each step
| is written to the activity log, and the overview tells them when pages are waiting for approval.
*/

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Fundraising\Enums\FundraiserStatus;
use App\Domain\Fundraising\Models\Fundraiser;
use App\Domain\Reporting\Enums\ActivityAction;
use App\Domain\Reporting\Models\Activity;
use App\Domain\Tenancy\Models\Tenant;
use App\Livewire\Tenant\CampaignForm;
use App\Livewire\Tenant\CampaignFundraisers;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Features\SupportTesting\Testable;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['name' => 'Sawt Charity', 'subdomain' => 'sawt', 'settings' => ['locale' => 'en']]);
    $this->owner = addMember($this->tenant, TenantRole::Owner);
    $this->campaign = asTenant($this->tenant, fn () => Campaign::factory()->published()->withFundraising()->create([
        'title' => ['ar' => 'كسوة الشتاء', 'en' => 'Winter clothes'],
    ]));
    $this->fundraisersUrl = 'http://sawt.amanah.test/campaigns/'.$this->campaign->id.'/fundraisers';
});

/**
 * A supporter page under the test campaign, with the given status.
 */
function supporterPage(FundraiserStatus $status = FundraiserStatus::Pending, string $name = 'Ahmed Ali', string $title = 'My birthday for warm coats'): Fundraiser
{
    return asTenant(test()->tenant, function () use ($status, $name, $title): Fundraiser {
        $fundraiser = Fundraiser::factory()->create([
            'campaign_id' => test()->campaign->id,
            'user_id' => User::factory()->create(['name' => $name])->id,
            'title' => $title,
        ]);
        $fundraiser->forceFill(['status' => $status])->save();

        return $fundraiser;
    });
}

function pageStatus(Fundraiser $fundraiser): FundraiserStatus
{
    return asTenant(test()->tenant, fn () => Fundraiser::withoutTenancy()->findOrFail($fundraiser->id)->status);
}

function fundraisersPageAs(User $user): Testable
{
    test()->actingAs($user);

    return livewireAsTenant(test()->tenant, CampaignFundraisers::class, ['campaign' => test()->campaign]);
}

it('lets an Owner approve a waiting page, and logs who approved whose page', function () {
    $page = supporterPage();

    fundraisersPageAs($this->owner)
        ->assertSee('My birthday for warm coats')
        ->assertSee('Ahmed Ali')
        ->call('changeStatus', $page->id, 'live')
        ->assertSet('status', '“My birthday for warm coats” is live.');

    expect(pageStatus($page))->toBe(FundraiserStatus::Live);

    $entry = asTenant($this->tenant, fn () => Activity::query()->sole());
    expect($entry->action)->toBe(ActivityAction::FundraiserApproved)
        ->and($entry->user_id)->toBe($this->owner->id)
        ->and($entry->sentence())
        ->toBe($this->owner->name.' approved the fundraising page “My birthday for warm coats” by Ahmed Ali.');
});

it('hides a page, shows it again and closes it for good', function () {
    $page = supporterPage(FundraiserStatus::Live);
    $component = fundraisersPageAs($this->owner);

    $component->call('changeStatus', $page->id, 'hidden');
    expect(pageStatus($page))->toBe(FundraiserStatus::Hidden);

    $component->call('changeStatus', $page->id, 'live');
    expect(pageStatus($page))->toBe(FundraiserStatus::Live);

    $component->call('changeStatus', $page->id, 'closed');
    expect(pageStatus($page))->toBe(FundraiserStatus::Closed);

    $component->call('changeStatus', $page->id, 'live')
        ->assertSet('error', 'A page that is “Closed” cannot become “Live”.');
    expect(pageStatus($page))->toBe(FundraiserStatus::Closed);

    expect(asTenant($this->tenant, fn () => Activity::query()->orderBy('id')->pluck('action')->all()))->toBe([
        ActivityAction::FundraiserHidden, ActivityAction::FundraiserShown, ActivityAction::FundraiserClosed,
    ]);
});

it('keeps a hidden page away from visitors and a closed page from new gifts', function () {
    $hidden = supporterPage(FundraiserStatus::Hidden);
    $closed = supporterPage(FundraiserStatus::Closed, 'Sara Omar', 'Coats for Gaza kids');

    $this->get('http://sawt.amanah.test/fundraisers/'.$hidden->slug)->assertNotFound();
    $this->get('http://sawt.amanah.test/fundraisers/'.$closed->slug)->assertOk()->assertSee('Coats for Gaza kids');
    expect(asTenant($this->tenant, fn () => $closed->fresh()->acceptsDonations()))->toBeFalse();
});

it('filters the list by status and counts each status', function () {
    supporterPage(FundraiserStatus::Pending, 'Ahmed Ali', 'Waiting page');
    supporterPage(FundraiserStatus::Live, 'Sara Omar', 'Live page');

    fundraisersPageAs($this->owner)->assertSee('Waiting page')->assertSee('Live page')
        ->assertSet('counts', ['' => 2, 'pending' => 1, 'live' => 1, 'hidden' => 0, 'closed' => 0]);

    $this->get($this->fundraisersUrl.'?filter=pending')->assertOk()->assertSee('Waiting page')->assertDontSee('Live page');
});

it('only changes pages of this campaign', function () {
    $other = asTenant($this->tenant, fn () => Fundraiser::factory()->create(['campaign_id' => Campaign::factory()->published()->create()->id]));

    expect(fn () => fundraisersPageAs($this->owner)->call('changeStatus', $other->id, 'live'))
        ->toThrow(ModelNotFoundException::class);
    expect(pageStatus($other))->toBe(FundraiserStatus::Pending);
});

it('is for Owners and Admins only', function () {
    $this->actingAs(addMember($this->tenant, TenantRole::Accountant))->get($this->fundraisersUrl)->assertForbidden();
    $this->actingAs(addMember($this->tenant, TenantRole::Admin))->get($this->fundraisersUrl)->assertOk();
});

it('refuses status changes while the charity is read-only', function () {
    $page = supporterPage();
    $this->tenant->forceFill(['status' => 'read_only'])->save();
    $this->actingAs($this->owner);

    $snapshot = livewireSnapshot($this->fundraisersUrl);
    livewireUpdate('http://sawt.amanah.test', $snapshot, 'changeStatus', [], [$page->id, 'live'])->assertStatus(423);

    expect(pageStatus($page))->toBe(FundraiserStatus::Pending);
});

it('approves through the real Livewire endpoint on the subdomain', function () {
    $page = supporterPage();
    $this->actingAs($this->owner);

    $snapshot = livewireSnapshot($this->fundraisersUrl);
    livewireUpdate('http://sawt.amanah.test', $snapshot, 'changeStatus', [], [$page->id, 'live'])->assertOk();

    expect(pageStatus($page))->toBe(FundraiserStatus::Live);
});

describe('campaign settings', function () {
    it('switches supporter pages on and approval off in the campaign form', function () {
        $campaign = asTenant($this->tenant, fn () => Campaign::factory()->published()->create());
        $this->actingAs($this->owner);

        livewireAsTenant($this->tenant, CampaignForm::class, ['campaign' => $campaign])
            ->assertSet('fundraising_enabled', false)
            ->assertSet('fundraisers_need_approval', true)
            ->set('fundraising_enabled', true)
            ->set('fundraisers_need_approval', false)
            ->call('save')
            ->assertHasNoErrors();

        asTenant($this->tenant, fn () => $campaign->refresh());
        expect($campaign->fundraising_enabled)->toBeTrue()
            ->and($campaign->fundraisers_need_approval)->toBeFalse();
    });

    it('hides the switches and keeps the stored choice when the plan has no supporter fundraising', function () {
        subscribeTenant($this->tenant, 'amanah_starter');
        $this->actingAs($this->owner);

        livewireAsTenant($this->tenant, CampaignForm::class, ['campaign' => $this->campaign])
            ->assertSee('Available on the Pro and Enterprise plans.')
            ->assertDontSee('Let supporters start their own pages')
            ->set('fundraising_enabled', false)
            ->call('save')
            ->assertHasNoErrors();

        expect(asTenant($this->tenant, fn () => $this->campaign->fresh()->fundraising_enabled))->toBeTrue();
    });
});

describe('overview', function () {
    it('tells Owners how many pages wait for approval and links to them', function () {
        supporterPage();
        supporterPage(FundraiserStatus::Pending, 'Sara Omar');

        $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')->assertOk()
            ->assertSee('2 fundraising pages are waiting for your approval')
            ->assertSee($this->fundraisersUrl.'?filter=pending', false);
    });

    it('shows accountants no approval alert and the campaigns list a waiting badge', function () {
        supporterPage();

        $this->actingAs(addMember($this->tenant, TenantRole::Accountant))->get('http://sawt.amanah.test/dashboard')
            ->assertOk()->assertDontSee('waiting for your approval');

        $this->actingAs($this->owner)->get('http://sawt.amanah.test/campaigns')->assertOk()
            ->assertSee($this->fundraisersUrl, false)
            ->assertSee('waiting for approval');
    });
});
