<?php

use App\Domain\Tenancy\Models\Tenant;
use App\Livewire\Auth\Login;
use App\Models\User;
use Livewire\Livewire;

function memberOf(Tenant $tenant, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $user->tenants()->attach($tenant);

    return $user;
}

it('shows the login page on the central domain', function () {
    $this->get('http://amanah.test/login')->assertOk()->assertSeeLivewire(Login::class);
});

it('logs a member in and sends them to their charity dashboard', function () {
    $user = memberOf(Tenant::factory()->create(['subdomain' => 'sawt']), ['email' => 'owner@example.com']);

    Livewire::test(Login::class)
        ->set('email', 'Owner@Example.com')
        ->set('password', 'password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect('http://sawt.amanah.test/dashboard');

    expect(auth()->id())->toBe($user->id);
});

it('returns to the page the user originally asked for', function () {
    memberOf(Tenant::factory()->create(['subdomain' => 'sawt']), ['email' => 'owner@example.com']);
    session()->put('url.intended', 'http://sawt.amanah.test/dashboard?tab=team');

    Livewire::test(Login::class)
        ->set('email', 'owner@example.com')
        ->set('password', 'password')
        ->call('login')
        ->assertRedirect('http://sawt.amanah.test/dashboard?tab=team');
});

it('rejects wrong credentials', function () {
    User::factory()->create(['email' => 'owner@example.com']);

    Livewire::test(Login::class)
        ->set('email', 'owner@example.com')
        ->set('password', 'wrong-password')
        ->call('login')
        ->assertHasErrors('email');

    expect(auth()->check())->toBeFalse();
});

it('throttles repeated failed logins', function () {
    User::factory()->create(['email' => 'owner@example.com']);

    foreach (range(1, 5) as $attempt) {
        Livewire::test(Login::class)->set('email', 'owner@example.com')->set('password', 'nope')->call('login');
    }

    Livewire::test(Login::class)
        ->set('email', 'owner@example.com')
        ->set('password', 'password')
        ->call('login')
        ->assertHasErrors('email');

    expect(auth()->check())->toBeFalse();
});

it('throttles one IP address that tries many different accounts', function () {
    User::factory()->create(['email' => 'owner@example.com']);

    foreach (range(1, Login::MAX_ATTEMPTS_PER_IP) as $attempt) {
        Livewire::test(Login::class)->set('email', "guess{$attempt}@example.com")->set('password', 'nope')->call('login');
    }

    Livewire::test(Login::class)
        ->set('email', 'owner@example.com')
        ->set('password', 'password')
        ->call('login')
        ->assertHasErrors('email');

    expect(auth()->check())->toBeFalse();
});

it('sends a user without a charity to the platform home', function () {
    $user = User::factory()->create();

    expect($user->homeUrl())->toBe(route('home'));
});

it('logs out', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('http://amanah.test/logout')->assertRedirect(route('home'));

    $this->assertGuest();
});
