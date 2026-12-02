<?php

/*
| FR-10: a failed payment emails the Owners; after the grace period (7 days), or as soon as the
| charity has no plan (free trial ended), it becomes read-only: everything stays visible, changes
| are refused. Paying or subscribing makes it active again.
*/

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Billing\Actions\SyncTenantAccess;
use App\Domain\Billing\Enums\ReadOnlyReason;
use App\Domain\Billing\Notifications\CharityIsReadOnly;
use App\Domain\Billing\Notifications\PaymentFailed;
use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Livewire\Tenant\Billing;
use App\Livewire\Tenant\Campaigns;
use App\Livewire\Tenant\TeamMembers;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->tenant = Tenant::factory()->create(['subdomain' => 'sawt', 'settings' => ['locale' => 'en']]);
    $this->owner = addMember($this->tenant, TenantRole::Owner);
    $this->admin = addMember($this->tenant, TenantRole::Admin);
});

function syncAccess(Tenant $tenant): ?ReadOnlyReason
{
    return app(SyncTenantAccess::class)->handle($tenant->fresh());
}

function makeReadOnly(Tenant $tenant): Tenant
{
    $tenant->update(['status' => TenantStatus::ReadOnly]);

    return $tenant;
}

describe('when a charity becomes read-only', function () {
    it('keeps a charity on its trial or a paid plan active', function () {
        expect(syncAccess($this->tenant))->toBeNull()
            ->and($this->tenant->fresh()->status)->toBe(TenantStatus::Active);

        $this->tenant->update(['trial_ends_at' => null]);
        subscribeTenant($this->tenant, 'amanah_starter');

        expect(syncAccess($this->tenant))->toBeNull();
        Notification::assertNothingSent();
    });

    it('makes the charity read-only when the free trial ended without a plan, and tells the Owners once', function () {
        $this->tenant->update(['trial_ends_at' => now()->subDay()]);

        expect(syncAccess($this->tenant))->toBe(ReadOnlyReason::NoPlan)
            ->and($this->tenant->fresh()->status)->toBe(TenantStatus::ReadOnly);

        Notification::assertSentTo($this->owner, CharityIsReadOnly::class, fn (CharityIsReadOnly $mail) => $mail->reason === ReadOnlyReason::NoPlan);
        Notification::assertNotSentTo($this->admin, CharityIsReadOnly::class);

        syncAccess($this->tenant);
        Notification::assertSentToTimes($this->owner, CharityIsReadOnly::class, 1);
    });

    it('gives a failed payment a 7-day grace period, then makes the charity read-only', function () {
        $this->tenant->update(['trial_ends_at' => null]);
        subscribeTenant($this->tenant, 'amanah_pro', ['stripe_status' => 'past_due']);

        expect(syncAccess($this->tenant))->toBeNull()
            ->and($this->tenant->fresh()->past_due_at)->not->toBeNull();

        $this->travel(6)->days();
        expect(syncAccess($this->tenant))->toBeNull();

        $this->travel(2)->days();
        expect(syncAccess($this->tenant))->toBe(ReadOnlyReason::Payment)
            ->and($this->tenant->fresh()->status)->toBe(TenantStatus::ReadOnly);
        Notification::assertSentTo($this->owner, CharityIsReadOnly::class, fn (CharityIsReadOnly $mail) => $mail->reason === ReadOnlyReason::Payment);
    });

    it('lets the daily command check every active and read-only charity, but not pending or suspended ones', function () {
        $this->tenant->update(['trial_ends_at' => now()->subDay()]);
        $pending = Tenant::factory()->pending()->withoutPlan()->create();
        $suspended = Tenant::factory()->suspended()->withoutPlan()->create();
        $paid = Tenant::factory()->create();

        $this->artisan('billing:check-access')->expectsOutputToContain('Read-only charities: 1.')->assertSuccessful();

        expect($this->tenant->fresh()->status)->toBe(TenantStatus::ReadOnly)
            ->and($pending->fresh()->status)->toBe(TenantStatus::Pending)
            ->and($suspended->fresh()->status)->toBe(TenantStatus::Suspended)
            ->and($paid->fresh()->status)->toBe(TenantStatus::Active);
    });

    it('runs the check every day', function () {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn (Event $event) => str_contains((string) $event->command, 'billing:check-access'));

        expect($events)->toHaveCount(1)
            ->and($events->first()->expression)->toBe('0 3 * * *');
    });
});

describe('getting out of read-only', function () {
    it('makes the charity active again once it has a paid plan, and ends the grace period', function () {
        $this->tenant->update(['trial_ends_at' => null]);
        makeReadOnly($this->tenant)->forceFill(['past_due_at' => now()->subDays(10)])->save();
        subscribeTenant($this->tenant, 'amanah_pro');

        expect(syncAccess($this->tenant))->toBeNull()
            ->and($this->tenant->fresh()->status)->toBe(TenantStatus::Active)
            ->and($this->tenant->fresh()->past_due_at)->toBeNull();
    });

    it('is lifted by the webhook as soon as Stripe says the subscription is paid', function () {
        $this->tenant->update(['trial_ends_at' => null]);
        subscribeTenant($this->tenant, 'amanah_pro', ['stripe_id' => 'sub_1', 'stripe_status' => 'past_due']);
        makeReadOnly($this->tenant)->forceFill(['past_due_at' => now()->subDays(10)])->save();

        stripeWebhook('customer.subscription.updated', stripeSubscription('amanah_pro', ['status' => 'active']))->assertOk();

        expect($this->tenant->fresh()->status)->toBe(TenantStatus::Active)
            ->and($this->tenant->fresh()->past_due_at)->toBeNull();
    });
});

describe('webhooks', function () {
    it('emails the Owners when a subscription payment fails and starts the grace period', function () {
        $this->tenant->update(['trial_ends_at' => null]);
        subscribeTenant($this->tenant, 'amanah_pro', ['stripe_id' => 'sub_1']);

        stripeWebhook('customer.subscription.updated', stripeSubscription('amanah_pro', ['status' => 'past_due']))->assertOk();
        stripeWebhook('invoice.payment_failed', [
            'id' => 'in_1', 'object' => 'invoice', 'customer' => 'cus_sawt',
            'parent' => ['subscription_details' => ['subscription' => 'sub_1']],
        ])->assertOk();

        Notification::assertSentTo($this->owner, PaymentFailed::class);
        Notification::assertNotSentTo($this->admin, PaymentFailed::class);
        expect($this->tenant->fresh()->past_due_at)->not->toBeNull()
            ->and($this->tenant->fresh()->status)->toBe(TenantStatus::Active);
    });

    it('ignores failed invoices that are not for a subscription', function () {
        subscribeTenant($this->tenant, 'amanah_pro');

        stripeWebhook('invoice.payment_failed', ['id' => 'in_2', 'object' => 'invoice', 'customer' => 'cus_sawt'])->assertOk();

        Notification::assertNotSentTo($this->owner, PaymentFailed::class);
    });
});

describe('emails', function () {
    it('explains a failed payment with the date read-only would start', function () {
        $this->travelTo('2027-03-01 10:00');
        subscribeTenant($this->tenant, 'amanah_pro', ['stripe_status' => 'past_due']);
        $this->tenant->forceFill(['past_due_at' => now()])->save();

        $mail = asTenant($this->tenant, fn () => (new PaymentFailed($this->tenant))->toMail($this->owner));

        expect($mail->subject)->toBe('Payment failed for '.$this->tenant->name)
            ->and($mail->introLines)->toContain('We could not take the payment for your Pro plan.')
            ->and(implode(' ', $mail->introLines))->toContain('before 8 March 2027')
            ->and($mail->actionUrl)->toBe('http://sawt.amanah.test/billing');
    });

    it('says why the charity became read-only and that nothing is deleted', function (ReadOnlyReason $reason, string $why, string $action) {
        $mail = (new CharityIsReadOnly($this->tenant, $reason))->toMail($this->owner);

        expect($mail->subject)->toBe($this->tenant->name.' is now read-only')
            ->and($mail->introLines[0])->toBe($why)
            ->and($mail->actionText)->toBe($action)
            ->and(implode(' ', $mail->introLines))->toContain('Nothing is deleted.');
    })->with([
        'payment' => [ReadOnlyReason::Payment, 'The payment for your plan is still missing after 7 days.', 'Update payment'],
        'no plan' => [ReadOnlyReason::NoPlan, 'Your charity has no plan: the free trial or the subscription has ended.', 'Choose a plan'],
    ]);
});

describe('a read-only dashboard', function () {
    beforeEach(function () {
        makeReadOnly($this->tenant);
        $this->actingAs($this->owner);
    });

    it('still shows every page, with a banner that leads the Owner to Billing', function () {
        $this->get('http://sawt.amanah.test/dashboard')->assertOk()
            ->assertSee('Your charity is read-only')
            ->assertSee('Reactivate in Billing');
        $this->get('http://sawt.amanah.test/campaigns')->assertOk();
        $this->get('http://sawt.amanah.test/team')->assertOk();
    });

    it('tells other members that only the Owner can reactivate it', function () {
        $this->actingAs($this->admin)->get('http://sawt.amanah.test/dashboard')
            ->assertSee('Only the charity Owner can reactivate it.')
            ->assertDontSee('Reactivate in Billing');
    });

    it('refuses changes', function () {
        $draft = asTenant($this->tenant, fn () => Campaign::factory()->create());

        livewireAsTenant($this->tenant, Campaigns::class)->call('publish', $draft->id)->assertStatus(423);
        livewireAsTenant($this->tenant, TeamMembers::class)
            ->set('invites.0.email', 'new@example.com')
            ->call('invite')->assertStatus(423);

        expect(asTenant($this->tenant, fn () => $draft->fresh()->status))->toBe(CampaignStatus::Draft);
    });

    it('still allows actions that store nothing, and Billing so the charity can pay', function () {
        livewireAsTenant($this->tenant, TeamMembers::class)->call('addRow')->assertOk();
        livewireAsTenant($this->tenant, Campaigns::class)->call('clearSearch')->assertOk();
        livewireAsTenant($this->tenant, Billing::class)->set('interval', 'yearly')->call('manage')
            ->assertOk()->assertSet('error', 'Choose a plan first.');
    });

    it('refuses changes through the real Livewire endpoint', function () {
        $draft = asTenant($this->tenant, fn () => Campaign::factory()->create());

        livewireUpdate('http://sawt.amanah.test', livewireSnapshot('http://sawt.amanah.test/campaigns'), 'publish', params: [$draft->id])
            ->assertStatus(423);
    });
});
