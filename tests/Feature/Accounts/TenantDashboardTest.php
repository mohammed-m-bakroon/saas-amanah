<?php

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Routing\Exceptions\UrlGenerationException;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['name' => 'Sawt Charity', 'subdomain' => 'sawt']);
});

it('shows the dashboard to a member, with their role', function () {
    $user = User::factory()->create(['locale' => 'en']);
    $user->tenants()->attach($this->tenant);
    asTenant($this->tenant, fn () => $user->assignRole(TenantRole::Owner->value));

    $this->actingAs($user)->get('http://sawt.amanah.test/dashboard')
        ->assertOk()
        ->assertSee('Sawt Charity')
        ->assertSee('Owner');
});

it('redirects guests to the central login', function () {
    $this->get('http://sawt.amanah.test/dashboard')->assertRedirect('http://amanah.test/login');
});

it('forbids users who are not members of this charity', function () {
    $outsider = User::factory()->create();
    $outsider->tenants()->attach(Tenant::factory()->create(['subdomain' => 'fajr']));

    $this->actingAs($outsider)->get('http://sawt.amanah.test/dashboard')->assertForbidden();
});

it('sends unverified members to the verification notice', function () {
    $user = User::factory()->unverified()->create();
    $user->tenants()->attach($this->tenant);

    $this->actingAs($user)->get('http://sawt.amanah.test/dashboard')
        ->assertRedirect('http://amanah.test/email/verify');
});

it('generates tenant route URLs for the bound tenant without passing the subdomain', function () {
    expect(asTenant($this->tenant, fn () => route('tenant.dashboard')))->toBe('http://sawt.amanah.test/dashboard');
});

it('refuses to generate tenant route URLs when no tenant is bound', function () {
    $this->get('http://sawt.amanah.test/');   // binds, then unbinds when the request ends

    route('tenant.dashboard');
})->throws(UrlGenerationException::class);
