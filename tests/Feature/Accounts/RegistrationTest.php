<?php

/*
| FR-01: charity registration.
*/

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Livewire\Auth\Register;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function registrationForm(array $overrides = []): array
{
    return array_merge([
        'charity_name' => 'Sawt Charity',
        'subdomain' => 'sawt',
        'name' => 'Mohammed',
        'email' => 'owner@example.com',
        'password' => 'secret-password',
        'password_confirmation' => 'secret-password',
    ], $overrides);
}

function submitRegistration(array $overrides = []): Testable
{
    $component = Livewire::test(Register::class);

    foreach (registrationForm($overrides) as $field => $value) {
        $component->set($field, $value);
    }

    return $component->call('register');
}

beforeEach(fn () => Notification::fake());

it('shows the registration page on the central domain', function () {
    $this->get('http://amanah.test/register')
        ->assertOk()
        ->assertSeeLivewire(Register::class);
});

it('registers a pending charity with its owner', function () {
    submitRegistration()
        ->assertHasNoErrors()
        ->assertRedirect(route('verification.notice'));

    $tenant = Tenant::where('subdomain', 'sawt')->sole();
    $user = User::where('email', 'owner@example.com')->sole();

    expect($tenant->name)->toBe('Sawt Charity')
        ->and($tenant->status)->toBe(TenantStatus::Pending)
        ->and($user->hasVerifiedEmail())->toBeFalse()
        ->and($user->isMemberOf($tenant))->toBeTrue()
        ->and(auth()->id())->toBe($user->id);

    asTenant($tenant, fn () => expect($user->hasRole(TenantRole::Owner->value))->toBeTrue());

    Notification::assertSentTo($user, VerifyEmail::class);
});

it('scopes the owner role to the new charity only', function () {
    $other = Tenant::factory()->create();

    submitRegistration();

    $user = User::where('email', 'owner@example.com')->sole();

    asTenant($other, fn () => expect($user->hasRole(TenantRole::Owner->value))->toBeFalse());
});

it('normalizes the subdomain and email to lowercase', function () {
    submitRegistration(['subdomain' => '  Al-Khair ', 'email' => 'Owner@Example.com'])->assertHasNoErrors();

    expect(Tenant::where('subdomain', 'al-khair')->exists())->toBeTrue()
        ->and(User::where('email', 'owner@example.com')->exists())->toBeTrue();
});

it('saves the current language as the charity and user default', function () {
    app()->setLocale('ar');

    submitRegistration()->assertHasNoErrors();

    expect(Tenant::sole()->locale())->toBe('ar')
        ->and(User::sole()->preferredLocale())->toBe('ar');
});

it('rejects reserved subdomains', function (string $subdomain) {
    submitRegistration(['subdomain' => $subdomain])->assertHasErrors(['subdomain' => 'not_in']);

    expect(Tenant::count())->toBe(0);
})->with(['www', 'app', 'admin', 'api']);

it('rejects malformed subdomains', function (string $subdomain) {
    submitRegistration(['subdomain' => $subdomain])->assertHasErrors('subdomain');
})->with([
    'too short' => 'ab',
    'leading hyphen' => '-sawt',
    'trailing hyphen' => 'sawt-',
    'underscore' => 'sa_wt',
    'dot (nested)' => 'a.sawt',
    'non-ascii' => 'صوت',
    'too long' => str_repeat('a', 64),
]);

it('rejects a subdomain that is already taken', function () {
    Tenant::factory()->create(['subdomain' => 'sawt']);

    submitRegistration()->assertHasErrors(['subdomain' => 'unique']);
});

it('validates the subdomain as soon as the field is left', function () {
    Livewire::test(Register::class)
        ->set('subdomain', 'WWW')
        ->assertSet('subdomain', 'www')
        ->assertHasErrors(['subdomain' => 'not_in']);
});

it('rejects an email that already has an account', function () {
    User::factory()->create(['email' => 'owner@example.com']);

    submitRegistration()->assertHasErrors(['email' => 'unique']);

    expect(Tenant::count())->toBe(0);
});

it('requires a confirmed password of at least 8 characters', function () {
    submitRegistration(['password' => 'short', 'password_confirmation' => 'short'])->assertHasErrors('password');
    submitRegistration(['password_confirmation' => 'different-one'])->assertHasErrors(['password' => 'confirmed']);
});

it('shows validation messages in Arabic', function () {
    app()->setLocale('ar');

    submitRegistration(['subdomain' => 'admin'])
        ->assertHasErrors('subdomain')
        ->assertSee('قيمة عنوان الموقع غير متاحة.');
});

it('redirects signed-in users away from the registration page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('http://amanah.test/register')->assertRedirect(route('home'));
});

it('limits how many charities one IP address registers per hour (NFR-04)', function () {
    foreach (range(1, Register::MAX_PER_HOUR) as $i) {
        submitRegistration(['subdomain' => "charity{$i}", 'email' => "owner{$i}@example.com"])->assertHasNoErrors();
        auth()->logout();
    }

    submitRegistration(['subdomain' => 'one-more', 'email' => 'more@example.com'])->assertHasErrors('email');
    expect(Tenant::where('subdomain', 'one-more')->exists())->toBeFalse();

    $this->travel(61)->minutes();
    submitRegistration(['subdomain' => 'one-more', 'email' => 'more@example.com'])->assertHasNoErrors();
});
