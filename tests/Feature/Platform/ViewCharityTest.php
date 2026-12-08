<?php

/*
| FR-24: a Super Admin opens a charity's dashboard from /admin to look at it. Every page opens,
| nothing can be changed, and the view ends with "Back to admin".
*/

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Platform\Inspection;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->create(['name' => 'Ada Admin', 'locale' => 'en']);
    $this->admin->forceFill(['is_super_admin' => true])->save();

    $this->tenant = Tenant::factory()->create(['name' => 'Sawt', 'subdomain' => 'sawt', 'settings' => ['locale' => 'en']]);
    addMember($this->tenant, TenantRole::Owner);
});

function startViewing(Tenant $tenant): void
{
    test()->post('http://amanah.test/admin/charities/'.$tenant->id.'/view')
        ->assertRedirect('http://sawt.amanah.test/dashboard');
}

it('keeps Super Admins out of a charity dashboard until they open it from the panel', function () {
    $this->actingAs($this->admin)->get('http://sawt.amanah.test/dashboard')->assertForbidden();
});

it('opens every page of the charity, read-only', function (string $path) {
    $this->actingAs($this->admin);
    startViewing($this->tenant);

    $this->get("http://sawt.amanah.test/$path")->assertOk()
        ->assertSee('Viewing Sawt as a platform admin.')
        ->assertSee('Back to admin')
        ->assertSee('Platform admin')
        ->assertDontSee('aria-disabled="true"', false);
})->with(['dashboard', 'campaigns', 'donors', 'activity', 'site', 'onboarding', 'team', 'payments', 'billing']);

it('shows the dashboard, not the setup wizard, for a charity that has not finished setup', function () {
    $this->tenant->forceFill(['onboarded_at' => null])->save();
    $this->actingAs($this->admin);
    startViewing($this->tenant);

    $this->get('http://sawt.amanah.test/dashboard')->assertOk()->assertSee('Viewing Sawt as a platform admin.');
});

it('refuses every change, also uploads, exports and billing, but lets them search', function () {
    $draft = asTenant($this->tenant, fn () => Campaign::factory()->create());
    $this->actingAs($this->admin);
    startViewing($this->tenant);

    $campaigns = livewireSnapshot('http://sawt.amanah.test/campaigns');
    livewireUpdate('http://sawt.amanah.test', $campaigns, 'publish', params: [$draft->id])->assertStatus(423);
    livewireUpdate('http://sawt.amanah.test', $campaigns, 'clearSearch')->assertOk();

    $form = livewireSnapshot('http://sawt.amanah.test/campaigns/create');
    livewireUpdate('http://sawt.amanah.test', $form, '_startUpload', params: ['image', [['name' => 'a.jpg', 'size' => 10, 'type' => 'image/jpeg']], false])->assertStatus(423);
    livewireUpdate('http://sawt.amanah.test', $form, 'save')->assertStatus(423);

    $donors = livewireSnapshot('http://sawt.amanah.test/donors');
    livewireUpdate('http://sawt.amanah.test', $donors, 'export')->assertStatus(423);

    $billing = livewireSnapshot('http://sawt.amanah.test/billing');
    livewireUpdate('http://sawt.amanah.test', $billing, 'choosePlan', params: ['starter'])->assertStatus(423);

    expect(asTenant($this->tenant, fn () => $draft->fresh()->status))->toBe(CampaignStatus::Draft);
});

it('only opens the charity that was chosen', function () {
    Tenant::factory()->create(['subdomain' => 'fajr']);
    $this->actingAs($this->admin);
    startViewing($this->tenant);

    $this->get('http://fajr.amanah.test/dashboard')->assertForbidden();
});

it('ends with Back to admin', function () {
    $this->actingAs($this->admin);
    startViewing($this->tenant);

    $this->delete('http://amanah.test/admin/view')->assertRedirect('http://amanah.test/admin/charities/'.$this->tenant->id);

    expect(session(Inspection::SESSION_KEY))->toBeNull();
    $this->get('http://sawt.amanah.test/dashboard')->assertForbidden();
});

it('is only for Super Admins, and not for suspended charities', function () {
    $this->actingAs(addMember(Tenant::factory()->create(['subdomain' => 'fajr']), TenantRole::Owner))
        ->post('http://amanah.test/admin/charities/'.$this->tenant->id.'/view')->assertNotFound();

    $this->tenant->forceFill(['status' => TenantStatus::Suspended])->save();
    $this->actingAs($this->admin)->post('http://amanah.test/admin/charities/'.$this->tenant->id.'/view')->assertStatus(409);
});

it('offers the button on the charity page', function () {
    $this->actingAs($this->admin)->get('http://amanah.test/admin/charities/'.$this->tenant->id)
        ->assertSee('Open dashboard (read-only)')
        ->assertSee('action="http://amanah.test/admin/charities/'.$this->tenant->id.'/view"', false);
});

it('opens the read-only view on the Activity page from "See the full log"', function () {
    $this->actingAs($this->admin)
        ->post('http://amanah.test/admin/charities/'.$this->tenant->id.'/view', ['to' => 'activity'])
        ->assertRedirect('http://sawt.amanah.test/activity');

    $this->get('http://sawt.amanah.test/activity')->assertOk()->assertSee('Viewing Sawt as a platform admin.');
});
