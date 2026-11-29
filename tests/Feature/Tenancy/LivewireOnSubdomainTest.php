<?php

/*
| Livewire components on a charity subdomain, through the real /livewire/update
| endpoint. Regression: ResolveTenant used to unbind the tenant as soon as
| Livewire's persistent-middleware pipeline returned, so every action 404'd.
*/

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use App\Models\User;

beforeEach(function () {
    // Already has a logo, so step 1 can be passed without uploading through the endpoint.
    $this->tenant = Tenant::factory()->notOnboarded()->create(['subdomain' => 'sawt', 'settings' => [
        'locale' => 'en',
        'logo_path' => 'tenants/logo.png',
    ]]);
    $this->owner = User::factory()->create(['locale' => 'en']);
    $this->owner->tenants()->attach($this->tenant);
    asTenant($this->tenant, fn () => $this->owner->assignRole(TenantRole::Owner->value));
});

it('runs component actions with the tenant bound', function () {
    $this->actingAs($this->owner);
    $snapshot = livewireSnapshot('http://sawt.amanah.test/onboarding');

    $response = livewireUpdate('http://sawt.amanah.test', $snapshot, 'next')->assertOk();

    expect(livewireResult($response)['data']['step'])->toBe(2);
});

it('saves to the right charity from a Livewire request', function () {
    $this->actingAs($this->owner);
    $snapshot = livewireSnapshot('http://sawt.amanah.test/onboarding');

    $step2 = livewireResult(livewireUpdate('http://sawt.amanah.test', $snapshot, 'next')->assertOk());

    livewireUpdate('http://sawt.amanah.test', $step2['snapshot'], 'next', [
        'primary_color' => '#123abc',
        'secondary_color' => '#fedcba',
    ])->assertOk();

    expect($this->tenant->fresh()->primaryColor())->toBe('#123abc');
});

it('leaves no tenant bound after a Livewire request', function () {
    $this->actingAs($this->owner);
    $snapshot = livewireSnapshot('http://sawt.amanah.test/onboarding');

    livewireUpdate('http://sawt.amanah.test', $snapshot, 'next')->assertOk();

    expect(app(TenantManager::class)->check())->toBeFalse();
});

it('returns validation errors through the endpoint instead of failing', function () {
    $this->tenant->mergeSettings(['logo_path' => null]);
    $this->actingAs($this->owner);
    $snapshot = livewireSnapshot('http://sawt.amanah.test/onboarding');

    $response = livewireUpdate('http://sawt.amanah.test', $snapshot, 'next')->assertOk();

    expect(livewireResult($response)['data']['step'])->toBe(1)
        ->and($response->json('components.0.effects.html'))->toContain('The logo field is required.');
});

it('refuses to replay a charity\'s component on another charity\'s subdomain', function () {
    Tenant::factory()->create(['subdomain' => 'fajr']);
    $this->actingAs($this->owner);
    $snapshot = livewireSnapshot('http://sawt.amanah.test/onboarding');

    livewireUpdate('http://fajr.amanah.test', $snapshot, 'next')->assertNotFound();

    expect($this->tenant->fresh()->settings)->not->toHaveKey('primary_color');
});

it('re-checks membership on every Livewire request', function () {
    $this->actingAs($this->owner);
    $snapshot = livewireSnapshot('http://sawt.amanah.test/onboarding');

    // Removed from the charity while the page was open.
    $this->owner->tenants()->detach($this->tenant);

    livewireUpdate('http://sawt.amanah.test', $snapshot, 'next')->assertForbidden();
});
