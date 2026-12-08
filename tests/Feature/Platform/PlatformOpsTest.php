<?php

/*
| FR-24 operations in the admin panel: system health, trials ending soon, extending a trial,
| and the admin activity log.
*/

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Donations\Models\WebhookEvent;
use App\Domain\Platform\Actions\ExtendTrial;
use App\Domain\Platform\Enums\AdminActionType;
use App\Domain\Platform\Models\AdminAction;
use App\Domain\Platform\PlatformMetrics;
use App\Domain\Platform\SystemHealth;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Livewire\Platform\CharityDetail;
use App\Models\User;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Notification::fake();
    Storage::fake('backups');
    $this->admin = User::factory()->create(['name' => 'Ada Admin', 'locale' => 'en']);
    $this->admin->forceFill(['is_super_admin' => true])->save();

    $this->tenant = Tenant::factory()->create(['name' => 'Sawt', 'subdomain' => 'sawt', 'settings' => ['locale' => 'en']]);
    $this->owner = addMember($this->tenant, TenantRole::Owner, ['email' => 'owner@sawt.org']);
});

/**
 * Pretend the scheduler ran a task, the way Laravel reports it.
 */
function finishTask(string $command, int $exitCode = 0): void
{
    $task = app(Schedule::class)->command($command);
    $task->exitCode = $exitCode;
    event(new ScheduledTaskFinished($task, 0.5));
}

/**
 * @return array<string, string> check key => status
 */
function healthStatuses(): array
{
    return collect(SystemHealth::checks())->pluck('status', 'key')->all();
}

describe('system health', function () {
    it('is all OK when nothing failed and every daily task ran', function () {
        finishTask('billing:check-access');
        finishTask('reporting:refresh-summaries --days=2');
        finishTask('exports:prune');
        finishTask('backup:database');
        finishTask('demo:seed --refresh');
        Storage::disk('backups')->put('database/amanah-today.sql.gz', 'dump');

        expect(SystemHealth::overall(SystemHealth::checks()))->toBe(SystemHealth::OK);
    });

    it('flags failed jobs and stuck donation events as problems', function () {
        DB::table('failed_jobs')->insert(['uuid' => 'x', 'connection' => 'redis', 'queue' => 'default', 'payload' => '{}', 'exception' => 'Boom', 'failed_at' => now()]);
        $stuck = WebhookEvent::query()->create(['stripe_event_id' => 'evt_1', 'type' => 'invoice.paid', 'payload' => []]);
        $stuck->forceFill(['created_at' => now()->subHour()])->save();
        // A fresh event is still being processed, not stuck.
        WebhookEvent::query()->create(['stripe_event_id' => 'evt_2', 'type' => 'invoice.paid', 'payload' => []]);

        expect(healthStatuses())->toMatchArray(['failed_jobs' => SystemHealth::PROBLEM, 'webhooks' => SystemHealth::PROBLEM])
            ->and(SystemHealth::overall(SystemHealth::checks()))->toBe(SystemHealth::PROBLEM);
    });

    it('warns about daily tasks that never ran or are late, and flags failed ones', function () {
        finishTask('billing:check-access', exitCode: 1);
        $this->travel(2)->days();
        finishTask('exports:prune');
        $this->travel(-27)->hours();
        finishTask('reporting:refresh-summaries --days=2');
        $this->travel(27)->hours();

        expect(healthStatuses())->toMatchArray([
            'task:billing:check-access' => SystemHealth::PROBLEM,
            'task:reporting:refresh-summaries' => SystemHealth::WARNING,
            'task:exports:prune' => SystemHealth::OK,
        ]);
    });

    it('shows the checks on its page and a summary on the overview', function () {
        $this->actingAs($this->admin)->get('http://amanah.test/admin/health')->assertOk()
            ->assertSee('Failed background jobs')
            ->assertSee('Not run yet')
            ->assertSee('sail artisan schedule:work');

        $this->get('http://amanah.test/admin')->assertSee('System health')->assertSee('5 checks need attention');
    });
});

describe('trials ending soon', function () {
    it('lists free trials ending within 7 days, soonest first, with the owner email', function () {
        $this->tenant->forceFill(['trial_ends_at' => now()->addDays(5)])->save();
        $soonest = Tenant::factory()->create(['name' => 'Fajr', 'subdomain' => 'fajr', 'trial_ends_at' => now()->addDays(2)]);
        Tenant::factory()->create(['name' => 'Later', 'subdomain' => 'later', 'trial_ends_at' => now()->addDays(10)]);
        $paying = Tenant::factory()->create(['name' => 'Paying', 'subdomain' => 'paying', 'trial_ends_at' => now()->addDays(3)]);
        subscribeTenant($paying);

        expect(PlatformMetrics::trialsEndingSoon()->pluck('name')->all())->toBe(['Fajr', 'Sawt']);

        $this->actingAs($this->admin)->get('http://amanah.test/admin')->assertOk()
            ->assertSeeInOrder(['Trials ending soon', 'Fajr', 'Sawt', 'System health'])
            ->assertSee('mailto:owner@sawt.org', false);
    });
});

describe('extending a trial', function () {
    it('adds days to a trial that is still running', function () {
        $this->tenant->forceFill(['trial_ends_at' => now()->addDays(3)->startOfMinute()])->save();
        $this->actingAs($this->admin);

        Livewire::test(CharityDetail::class, ['tenant' => $this->tenant])->call('extendTrial', 7)
            ->assertSee('now ends on');

        expect($this->tenant->fresh()->trial_ends_at->toDateString())->toBe(now()->addDays(10)->toDateString())
            ->and(AdminAction::query()->sole())
            ->action->toBe(AdminActionType::TrialExtended)
            ->properties->toMatchArray(['days' => 7, 'charity_name' => 'Sawt', 'admin_name' => 'Ada Admin']);
    });

    it('opens a charity made read-only by an ended trial again', function () {
        $this->tenant->forceFill([
            'trial_ends_at' => now()->subDays(3), 'status' => TenantStatus::ReadOnly,
        ])->save();

        app(ExtendTrial::class)->handle($this->tenant, $this->admin, 14);

        expect($this->tenant->fresh())
            ->status->toBe(TenantStatus::Active)
            ->and($this->tenant->fresh()->trial_ends_at->toDateString())->toBe(now()->addDays(14)->toDateString());
    });

    it('is not offered to paying or suspended charities, and only for 7 or 14 days', function () {
        subscribeTenant($this->tenant);
        $this->actingAs($this->admin);

        $this->get('http://amanah.test/admin/charities/'.$this->tenant->id)->assertDontSee('Free trial');
        expect(fn () => app(ExtendTrial::class)->handle($this->tenant, $this->admin, 7))->toThrow(DomainException::class);

        $other = Tenant::factory()->create(['subdomain' => 'fajr', 'status' => TenantStatus::Suspended]);
        expect(fn () => app(ExtendTrial::class)->handle($other, $this->admin, 7))->toThrow(DomainException::class)
            ->and(fn () => app(ExtendTrial::class)->handle($this->tenant, $this->admin, 30))->toThrow(InvalidArgumentException::class)
            ->and(AdminAction::query()->count())->toBe(0);
    });

    it('offers 7 and 14 days on the charity page', function () {
        $this->actingAs($this->admin)->get('http://amanah.test/admin/charities/'.$this->tenant->id)
            ->assertSee('Free trial')
            ->assertSee('extendTrial(7)', false)
            ->assertSee('extendTrial(14)', false);
    });
});

describe('admin activity log', function () {
    it('records suspensions, reactivations and opened dashboards with who and why', function () {
        $this->actingAs($this->admin);
        $detail = Livewire::test(CharityDetail::class, ['tenant' => $this->tenant]);
        $detail->set('reason', 'Spam campaigns reported')->call('suspend');
        $detail->call('reactivate');
        $this->post('http://amanah.test/admin/charities/'.$this->tenant->id.'/view');

        expect(AdminAction::query()->orderBy('id')->pluck('action')->all())->toBe([
            AdminActionType::CharitySuspended, AdminActionType::CharityReactivated, AdminActionType::DashboardViewed,
        ]);

        $this->get('http://amanah.test/admin/activity')->assertOk()
            ->assertSeeInOrder([
                'Ada Admin opened the dashboard of Sawt (read-only)',
                'Ada Admin reactivated Sawt',
                'Ada Admin suspended Sawt',
                'Spam campaigns reported',
            ]);
        $this->get('http://amanah.test/admin/charities/'.$this->tenant->id)->assertSee('Admin history')->assertSee('Ada Admin suspended Sawt');
        $this->get('http://amanah.test/admin')->assertSee('Recent admin activity')->assertSee('Ada Admin reactivated Sawt');
    });

    it('still reads after the admin and the charity are gone', function () {
        AdminAction::record(AdminActionType::CharitySuspended, $this->admin, $this->tenant, ['reason' => 'Fraud']);
        $other = User::factory()->create();
        $other->forceFill(['is_super_admin' => true])->save();
        $this->admin->delete();
        $this->tenant->delete();

        $this->actingAs($other)->get('http://amanah.test/admin/activity')->assertSee('Ada Admin suspended Sawt');
    });
});
