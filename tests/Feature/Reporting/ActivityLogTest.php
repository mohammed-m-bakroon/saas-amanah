<?php

/*
| FR-23: key actions are written to the charity's activity log; Owners and Admins read it on
| /activity and in the overview's "Recent activity".
*/

use App\Domain\Accounts\Actions\RemoveMember;
use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Reporting\ActivityLog;
use App\Domain\Reporting\Enums\ActivityAction;
use App\Domain\Reporting\Models\Activity;
use App\Domain\Tenancy\Models\Tenant;
use App\Livewire\Tenant\Campaigns;
use App\Livewire\Tenant\TeamMembers;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->tenant = Tenant::factory()->create(['subdomain' => 'sawt', 'settings' => ['locale' => 'en']]);
    $this->owner = addMember($this->tenant, TenantRole::Owner, ['name' => 'Huda']);
});

it('logs publishing a campaign through the real Livewire endpoint', function () {
    $campaign = asTenant($this->tenant, fn () => Campaign::factory()->create(['title' => ['en' => 'Winter clothes', 'ar' => 'كسوة الشتاء']]));
    $this->actingAs($this->owner);

    $snapshot = livewireSnapshot('http://sawt.amanah.test/campaigns');
    livewireUpdate('http://sawt.amanah.test', $snapshot, 'publish', params: [$campaign->id])->assertOk();

    $entry = asTenant($this->tenant, fn () => Activity::query()->sole());
    expect($entry->action)->toBe(ActivityAction::CampaignPublished)
        ->and($entry->user_id)->toBe($this->owner->id)
        ->and($entry->subject_id)->toBe($campaign->id)
        ->and($entry->sentence())->toBe('Huda published the campaign “Winter clothes”.');

    app()->setLocale('ar');
    expect($entry->sentence())->toContain('كسوة الشتاء');
});

it('keeps the campaign title after the draft is deleted', function () {
    $campaign = asTenant($this->tenant, fn () => Campaign::factory()->create(['title' => ['en' => 'Old draft', 'ar' => 'مسودة']]));
    $this->actingAs($this->owner);

    livewireAsTenant($this->tenant, Campaigns::class)->call('delete', $campaign->id);

    expect(asTenant($this->tenant, fn () => Activity::query()->sole()->sentence()))->toBe('Huda deleted the draft “Old draft”.');
});

it('logs invitations, joining and removal with the details at the time', function () {
    $this->actingAs($this->owner);
    livewireAsTenant($this->tenant, TeamMembers::class)
        ->set('invites', [['email' => 'omar@example.com', 'role' => TenantRole::Accountant->value]])
        ->call('invite')->assertHasNoErrors();

    $member = addMember($this->tenant, TenantRole::Admin, ['email' => 'sara@example.com']);
    app(RemoveMember::class)->handle($this->tenant, $member);

    $sentences = asTenant($this->tenant, fn () => Activity::query()->orderBy('id')->get()->map->sentence()->all());
    expect($sentences)->toBe([
        'Huda invited omar@example.com as Accountant.',
        'Huda removed sara@example.com from the team.',
    ]);
});

it('writes repeated edits of one subject once per quiet period', function () {
    $this->actingAs($this->owner);
    $log = app(ActivityLog::class);

    asTenant($this->tenant, function () use ($log) {
        expect($log->record(ActivityAction::SiteUpdated))->not->toBeNull()
            ->and($log->record(ActivityAction::SiteUpdated))->toBeNull();

        $this->travel(31)->minutes();
        expect($log->record(ActivityAction::SiteUpdated))->not->toBeNull()
            ->and(Activity::query()->count())->toBe(2);
    });
});

it('names a removed user as a former member', function () {
    $entry = asTenant($this->tenant, fn () => Activity::factory()->create(['user_id' => null, 'action' => ActivityAction::SiteUpdated]));

    expect($entry->sentence())->toBe('A former member updated the public site.');
});

it('shows the log to Owners and Admins only', function () {
    asTenant($this->tenant, fn () => Activity::factory()->create(['user_id' => $this->owner->id, 'action' => ActivityAction::SiteUpdated]));
    $admin = addMember($this->tenant, TenantRole::Admin);
    $accountant = addMember($this->tenant, TenantRole::Accountant);

    $this->actingAs($this->owner)->get('http://sawt.amanah.test/activity')->assertOk()->assertSee('Huda updated the public site.');
    $this->actingAs($admin)->get('http://sawt.amanah.test/dashboard')->assertOk()
        ->assertSee('Recent activity')->assertSee('Huda updated the public site.');

    $this->actingAs($accountant)->get('http://sawt.amanah.test/activity')->assertForbidden();
    $this->actingAs($accountant)->get('http://sawt.amanah.test/dashboard')->assertOk()->assertDontSee('Recent activity');
});

it('never shows another charity’s entries', function () {
    $fajr = Tenant::factory()->create(['subdomain' => 'fajr']);
    asTenant($fajr, fn () => Activity::factory()->create(['action' => ActivityAction::BrandingUpdated]));

    $this->actingAs($this->owner)->get('http://sawt.amanah.test/activity')->assertOk()
        ->assertSee('Nothing here yet')->assertDontSee('updated the branding');
});
