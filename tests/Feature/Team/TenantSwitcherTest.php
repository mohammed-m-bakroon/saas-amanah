<?php

/*
| FR-05: users who belong to several charities can switch between them.
*/

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Tenancy\Models\Tenant;
use App\Livewire\Auth\Login;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->sawt = Tenant::factory()->create(['name' => 'Sawt Charity', 'subdomain' => 'sawt']);
    $this->fajr = Tenant::factory()->create(['name' => 'Fajr Foundation', 'subdomain' => 'fajr']);
});

it('sends someone in several charities to a chooser after login', function () {
    $user = addMember($this->sawt, TenantRole::Owner, ['email' => 'both@example.com']);
    $user->tenants()->attach($this->fajr);

    Livewire::test(Login::class)
        ->set('email', 'both@example.com')
        ->set('password', 'password')
        ->call('login')
        ->assertRedirect('http://amanah.test/charities');

    $this->get('http://amanah.test/charities')
        ->assertOk()
        ->assertSee('Sawt Charity')
        ->assertSee('Fajr Foundation')
        ->assertSee('http://fajr.amanah.test/dashboard');
});

it('shows a switcher in the header with every charity of the user', function () {
    $user = addMember($this->sawt, TenantRole::Owner);
    $user->tenants()->attach($this->fajr);

    $this->actingAs($user)->get('http://sawt.amanah.test/dashboard')
        ->assertSee('Switch charity')
        ->assertSee('http://fajr.amanah.test/dashboard')
        ->assertSee('aria-current="page"', false);
});

it('shows no switcher to someone in one charity', function () {
    $user = addMember($this->sawt, TenantRole::Owner);

    expect($user->homeUrl())->toBe('http://sawt.amanah.test/dashboard');

    $this->actingAs($user)->get('http://sawt.amanah.test/dashboard')->assertDontSee('Switch charity');
});

it('keeps the chooser for signed-in, verified users', function () {
    $this->get('http://amanah.test/charities')->assertRedirect('http://amanah.test/login');

    $this->actingAs(User::factory()->unverified()->create())
        ->get('http://amanah.test/charities')
        ->assertRedirect('http://amanah.test/email/verify');
});
