<?php

/*
| FR-02: email verification gates tenant activation (pending → active).
*/

use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

function pendingOwner(): array
{
    $tenant = Tenant::factory()->pending()->create(['subdomain' => 'sawt']);
    $user = User::factory()->unverified()->create();
    $user->tenants()->attach($tenant);

    return [$tenant, $user];
}

function verificationUrl(User $user, ?string $hash = null): string
{
    return URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->id,
        'hash' => $hash ?? sha1($user->email),
    ]);
}

it('shows the notice to an unverified user', function () {
    [, $user] = pendingOwner();

    $this->actingAs($user)->get('http://amanah.test/email/verify')
        ->assertOk()
        ->assertSee($user->email);
});

it('activates the pending charity and opens its dashboard', function () {
    [$tenant, $user] = pendingOwner();

    $this->actingAs($user)->get(verificationUrl($user))
        ->assertRedirect('http://sawt.amanah.test/dashboard');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue()
        ->and($tenant->fresh()->status)->toBe(TenantStatus::Active);
});

it('leaves charities the user does not belong to untouched', function () {
    [, $user] = pendingOwner();
    $other = Tenant::factory()->pending()->create();

    $this->actingAs($user)->get(verificationUrl($user));

    expect($other->fresh()->status)->toBe(TenantStatus::Pending);
});

it('does not re-activate a suspended charity', function () {
    [$tenant, $user] = pendingOwner();
    $tenant->update(['status' => TenantStatus::Suspended]);

    $this->actingAs($user)->get(verificationUrl($user));

    expect($tenant->fresh()->status)->toBe(TenantStatus::Suspended);
});

it('rejects a link with a wrong hash', function () {
    [$tenant, $user] = pendingOwner();

    $this->actingAs($user)->get(verificationUrl($user, sha1('someone@else.com')))->assertForbidden();

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse()
        ->and($tenant->fresh()->status)->toBe(TenantStatus::Pending);
});

it('rejects an unsigned link', function () {
    [, $user] = pendingOwner();

    $this->actingAs($user)
        ->get('http://amanah.test/email/verify/'.$user->id.'/'.sha1($user->email))
        ->assertForbidden();
});

it('resends the verification email', function () {
    Notification::fake();
    [, $user] = pendingOwner();

    $this->actingAs($user)->from('http://amanah.test/email/verify')
        ->post('http://amanah.test/email/verification-notification')
        ->assertRedirect('http://amanah.test/email/verify')
        ->assertSessionHas('status', 'verification-link-sent');

    Notification::assertSentTo($user, VerifyEmail::class);
});

it('sends verified users from the notice to their dashboard', function () {
    [$tenant, $user] = pendingOwner();
    $user->markEmailAsVerified();

    $this->actingAs($user)->get('http://amanah.test/email/verify')
        ->assertRedirect('http://sawt.amanah.test/dashboard');

    $this->actingAs($user)->post('http://amanah.test/email/verification-notification')
        ->assertRedirect('http://sawt.amanah.test/dashboard');
});

it('sends the verification email in the user\'s language', function () {
    Notification::fake();
    [, $user] = pendingOwner();
    $user->update(['locale' => 'ar']);

    $user->sendEmailVerificationNotification();

    Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification, array $channels, User $notifiable, ?string $locale) {
        return $locale === 'ar';
    });
});
