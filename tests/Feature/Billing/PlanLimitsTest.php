<?php

/*
| FR-09: the plan limits published campaigns and team members (members + pending invitations).
| Starter = 3 campaigns / 2 members, trial = Pro (20 / 5), Enterprise = unlimited, no plan = nothing new.
*/

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Accounts\Models\Invitation;
use App\Domain\Accounts\Notifications\TeamInvitation;
use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Tenancy\Models\Tenant;
use App\Livewire\Tenant\Billing;
use App\Livewire\Tenant\Campaigns;
use App\Livewire\Tenant\TeamMembers;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['subdomain' => 'sawt', 'settings' => ['locale' => 'en']]);
    $this->owner = addMember($this->tenant, TenantRole::Owner);
    $this->actingAs($this->owner);
    Notification::fake();
});

function campaignsWithStatus(Tenant $tenant, int $count, CampaignStatus $status): void
{
    asTenant($tenant, function () use ($count, $status): void {
        Campaign::factory()->count($count)->create()->each(function (Campaign $campaign) use ($status): void {
            $campaign->status = $status;
            $campaign->save();
        });
    });
}

function draftCampaign(Tenant $tenant): Campaign
{
    return asTenant($tenant, fn (): Campaign => Campaign::factory()->create());
}

function pendingInvitation(Tenant $tenant, string $email, ?DateTimeInterface $expiresAt = null): Invitation
{
    return asTenant($tenant, fn (): Invitation => Invitation::create([
        'email' => $email, 'role' => TenantRole::Accountant, 'expires_at' => $expiresAt ?? now()->addDays(7),
    ]));
}

function statusOf(Tenant $tenant, Campaign $campaign): CampaignStatus
{
    return asTenant($tenant, fn (): CampaignStatus => $campaign->fresh()->status);
}

describe('published campaigns', function () {
    it('publishes while the plan has room', function () {
        subscribeTenant($this->tenant, 'amanah_starter');
        campaignsWithStatus($this->tenant, 2, CampaignStatus::Published);
        $draft = draftCampaign($this->tenant);

        livewireAsTenant($this->tenant, Campaigns::class)->call('publish', $draft->id)->assertSet('error', null);

        expect(statusOf($this->tenant, $draft))->toBe(CampaignStatus::Published);
    });

    it('stops publishing at the plan limit and says why', function () {
        subscribeTenant($this->tenant, 'amanah_starter');
        campaignsWithStatus($this->tenant, 3, CampaignStatus::Published);
        $draft = draftCampaign($this->tenant);

        livewireAsTenant($this->tenant, Campaigns::class)
            ->call('publish', $draft->id)
            ->assertSet('error', 'Your Starter plan allows 3 published campaigns. Complete or archive one, or upgrade your plan.');

        expect(statusOf($this->tenant, $draft))->toBe(CampaignStatus::Draft);
    });

    it('does not count completed or archived campaigns', function () {
        subscribeTenant($this->tenant, 'amanah_starter');
        campaignsWithStatus($this->tenant, 2, CampaignStatus::Published);
        campaignsWithStatus($this->tenant, 2, CampaignStatus::Completed);
        campaignsWithStatus($this->tenant, 2, CampaignStatus::Archived);
        $draft = draftCampaign($this->tenant);

        livewireAsTenant($this->tenant, Campaigns::class)->call('publish', $draft->id);

        expect(statusOf($this->tenant, $draft))->toBe(CampaignStatus::Published);
    });

    it('has no campaign limit on Enterprise', function () {
        subscribeTenant($this->tenant, 'amanah_enterprise');
        campaignsWithStatus($this->tenant, 25, CampaignStatus::Published);
        $draft = draftCampaign($this->tenant);

        livewireAsTenant($this->tenant, Campaigns::class)->call('publish', $draft->id);

        expect(statusOf($this->tenant, $draft))->toBe(CampaignStatus::Published);
    });

    it('uses the Pro limits during the free trial', function () {
        campaignsWithStatus($this->tenant, 19, CampaignStatus::Published);
        $draft = draftCampaign($this->tenant);
        $last = draftCampaign($this->tenant);

        livewireAsTenant($this->tenant, Campaigns::class)
            ->call('publish', $draft->id)->assertSet('error', null)
            ->call('publish', $last->id)->assertSet('error', 'Your Pro plan allows 20 published campaigns. Complete or archive one, or upgrade your plan.');
    });

    it('lets nothing be published without a plan, and keeps what is already published', function () {
        $this->tenant->update(['trial_ends_at' => now()->subDay()]);
        campaignsWithStatus($this->tenant, 1, CampaignStatus::Published);
        $draft = draftCampaign($this->tenant);

        livewireAsTenant($this->tenant, Campaigns::class)
            ->call('publish', $draft->id)
            ->assertSet('error', 'Choose a plan to publish campaigns.');

        expect(asTenant($this->tenant, fn () => Campaign::query()->published()->count()))->toBe(1);
    });
});

describe('team members', function () {
    it('counts members and pending invitations against the limit', function () {
        subscribeTenant($this->tenant, 'amanah_starter');
        pendingInvitation($this->tenant, 'waiting@example.com');

        livewireAsTenant($this->tenant, TeamMembers::class)
            ->set('invites.0.email', 'new@example.com')
            ->call('invite')
            ->assertHasErrors('invites')
            ->assertSee('Your Starter plan allows 2 team members, including pending invitations. Remove a member or cancel an invitation, or upgrade your plan.');

        Notification::assertNothingSent();
    });

    it('sends nothing when a batch does not fit, and says how many still fit', function () {
        subscribeTenant($this->tenant, 'amanah_pro');

        // The form only offers 4 rows; a hand-made request with 5 is still refused by the server.
        livewireAsTenant($this->tenant, TeamMembers::class)
            ->set('invites', collect(['a', 'b', 'c', 'd', 'e'])
                ->map(fn (string $name): array => ['email' => "$name@example.com", 'role' => TenantRole::Accountant->value])->all())
            ->call('invite')
            ->assertHasErrors('invites')
            ->assertSee('You can invite 4 more people.');

        Notification::assertNothingSent();
        expect(asTenant($this->tenant, fn () => Invitation::count()))->toBe(0);
    });

    it('says how many people can still be invited and offers no more rows than that', function () {
        subscribeTenant($this->tenant, 'amanah_pro');
        pendingInvitation($this->tenant, 'waiting@example.com');

        $page = livewireAsTenant($this->tenant, TeamMembers::class)
            ->assertSee('Your Pro plan allows 5 team members, including pending invitations.')
            ->assertSee('You can invite 3 more people.')
            ->call('addRow')->call('addRow')->call('addRow')->call('addRow');

        expect($page->get('invites'))->toHaveCount(3);
        $page->assertSee('That is everyone your plan has room for right now.')->assertDontSee('Add another member');
    });

    it('disables the invite form when the team is full', function () {
        subscribeTenant($this->tenant, 'amanah_starter');
        pendingInvitation($this->tenant, 'waiting@example.com');

        $page = livewireAsTenant($this->tenant, TeamMembers::class)
            ->assertSee('Your team is full.')
            ->assertSee('<fieldset disabled', false)
            ->assertSee('http://sawt.amanah.test/billing', false)
            ->assertDontSee('Add another member')
            ->call('addRow');

        expect($page->get('invites'))->toHaveCount(1);
    });

    it('shows no seat hint on Enterprise', function () {
        subscribeTenant($this->tenant, 'amanah_enterprise');

        livewireAsTenant($this->tenant, TeamMembers::class)
            ->assertDontSee('You can invite')
            ->assertDontSee('Your team is full.')
            ->assertSee('Add another member');
    });

    it('invites while the plan has room', function () {
        subscribeTenant($this->tenant, 'amanah_starter');

        livewireAsTenant($this->tenant, TeamMembers::class)
            ->set('invites.0.email', 'new@example.com')
            ->call('invite')
            ->assertHasNoErrors();

        Notification::assertSentOnDemandTimes(TeamInvitation::class, 1);
    });

    it('lets a pending invitation be sent again when the team is full', function () {
        subscribeTenant($this->tenant, 'amanah_starter');
        $invitation = pendingInvitation($this->tenant, 'waiting@example.com');

        livewireAsTenant($this->tenant, TeamMembers::class)
            ->set('invites.0.email', 'waiting@example.com')
            ->call('invite')
            ->assertHasNoErrors()
            ->call('resend', $invitation->id)
            ->assertSet('error', null);

        Notification::assertSentOnDemandTimes(TeamInvitation::class, 2);
    });

    it('needs a free seat to send an expired invitation again', function () {
        subscribeTenant($this->tenant, 'amanah_starter');
        $expired = pendingInvitation($this->tenant, 'late@example.com', now()->subDay());
        addMember($this->tenant, TenantRole::Admin);

        livewireAsTenant($this->tenant, TeamMembers::class)
            ->call('resend', $expired->id)
            ->assertSet('error', 'Your Starter plan allows 2 team members, including pending invitations. Remove a member or cancel an invitation, or upgrade your plan.');

        Notification::assertNothingSent();
    });

    it('lets nobody be invited without a plan', function () {
        $this->tenant->update(['trial_ends_at' => null]);

        livewireAsTenant($this->tenant, TeamMembers::class)
            ->set('invites.0.email', 'new@example.com')
            ->call('invite')
            ->assertSee('Choose a plan to invite team members.');

        Notification::assertNothingSent();
    });
});

it('shows the plan usage on the billing page', function () {
    subscribeTenant($this->tenant, 'amanah_starter');
    campaignsWithStatus($this->tenant, 3, CampaignStatus::Published);
    pendingInvitation($this->tenant, 'waiting@example.com');

    livewireAsTenant($this->tenant, Billing::class)
        ->assertSeeInOrder(['Plan usage', 'Published campaigns', '3 of 3', 'Limit reached', 'Team members', '2 of 2']);
});

it('shows unlimited on Enterprise', function () {
    subscribeTenant($this->tenant, 'amanah_enterprise');

    livewireAsTenant($this->tenant, Billing::class)->assertSee('Unlimited');
});

it('enforces the campaign limit through the real Livewire endpoint', function () {
    subscribeTenant($this->tenant, 'amanah_starter');
    campaignsWithStatus($this->tenant, 3, CampaignStatus::Published);
    $draft = draftCampaign($this->tenant);

    $response = livewireUpdate('http://sawt.amanah.test', livewireSnapshot('http://sawt.amanah.test/campaigns'), 'publish', params: [$draft->id]);

    $response->assertOk();
    expect($response->getContent())->toContain('Your Starter plan allows 3 published campaigns.')
        ->and(statusOf($this->tenant, $draft))->toBe(CampaignStatus::Draft);
});
