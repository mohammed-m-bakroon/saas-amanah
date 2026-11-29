<?php

use App\Domain\Tenancy\TenantManager;
use App\Http\Middleware\EnsureTenantMember;
use App\Http\Middleware\EnsureTenantOnboarded;
use App\Livewire\Tenant\OnboardingWizard;
use Illuminate\Support\Facades\Route;

/*
| Routes served on {subdomain}.{central_domain}. Every route here runs behind
| ResolveTenant, so a tenant is always bound.
*/

Route::get('/', function (TenantManager $tenants) {
    return view('tenant.home', ['tenant' => $tenants->current()]);
})->name('tenant.home');

// Charity dashboard: members only.
Route::middleware(['auth', 'verified', EnsureTenantMember::class])->group(function () {
    // FR-03. Authorization (Owner/Admin) happens in the component.
    Route::get('/onboarding', OnboardingWizard::class)->name('tenant.onboarding');

    Route::middleware(EnsureTenantOnboarded::class)->group(function () {
        Route::get('/dashboard', function (TenantManager $tenants) {
            return view('tenant.dashboard', ['tenant' => $tenants->current()]);
        })->name('tenant.dashboard');
    });
});

// Unknown URLs still pass through ResolveTenant and SetLocale, so the 404 page is translated.
Route::fallback(fn () => abort(404));
