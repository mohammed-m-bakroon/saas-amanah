<?php

/*
| Week 2 acceptance: a new charity goes from the registration form to its own
| dashboard on its own subdomain (register → verify email → dashboard).
*/

use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Livewire\Auth\Register;
use App\Livewire\Tenant\OnboardingWizard;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('takes a new charity from registration to its dashboard', function () {
    Notification::fake();

    // 1. Register on the central domain.
    $this->get('http://amanah.test/register')->assertOk();

    Livewire::test(Register::class)
        ->set('charity_name', 'Fajr Foundation')
        ->set('subdomain', 'fajr')
        ->set('name', 'Aisha')
        ->set('email', 'aisha@example.com')
        ->set('password', 'secret-password')
        ->set('password_confirmation', 'secret-password')
        ->call('register')
        ->assertRedirect(route('verification.notice'));

    $user = User::where('email', 'aisha@example.com')->sole();
    $tenant = Tenant::where('subdomain', 'fajr')->sole();

    // FR-07: the free trial starts at sign-up, no card needed.
    expect($tenant->onGenericTrial())->toBeTrue()
        ->and((int) round(now()->diffInDays($tenant->trial_ends_at)))->toBe(14);

    // 2. Pending until verified: the dashboard is not reachable yet.
    $this->actingAs($user)->get('http://fajr.amanah.test/dashboard')
        ->assertRedirect('http://amanah.test/email/verify');

    // 3. Click the link from the email.
    $link = null;
    Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $mail) use ($user, &$link) {
        $link = $mail->toMail($user)->actionUrl;

        return true;
    });

    $this->get($link)->assertRedirect('http://fajr.amanah.test/dashboard');

    expect($tenant->fresh()->status)->toBe(TenantStatus::Active);

    // 4. First visit: the onboarding wizard (FR-03).
    $this->get('http://fajr.amanah.test/dashboard')
        ->assertRedirect('http://fajr.amanah.test/onboarding');

    Storage::fake(Tenant::LOGO_DISK);
    livewireAsTenant($tenant, OnboardingWizard::class)
        ->call('next')->assertHasErrors(['logo' => 'required'])
        ->set('logo', UploadedFile::fake()->image('logo.png'))->call('next')  // logo
        ->set('primary_color', '#0f766e')->call('next')  // colors
        ->set('currency', 'SAR')->call('next')           // currency
        ->set('locale', 'ar')->call('next')              // language
        ->assertRedirect('http://fajr.amanah.test/dashboard');

    // 5. The dashboard on the charity's own subdomain, with its branding.
    $this->get('http://fajr.amanah.test/dashboard')
        ->assertOk()
        ->assertSee('Fajr Foundation')
        ->assertSee('Owner')
        ->assertSee('SAR')
        ->assertSee('--brand-primary: #0f766e', false);
});
