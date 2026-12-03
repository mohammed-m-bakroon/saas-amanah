<?php

use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Platform\OverviewController;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Platform\Charities;
use App\Livewire\Platform\CharityDetail;
use Illuminate\Support\Facades\Route;

/*
| Platform routes on the central domain: marketing, registration, auth.
*/

Route::view('/', 'welcome')->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/register', Register::class)->name('register');
    Route::get('/login', Login::class)->name('login');
});

Route::middleware('auth')->group(function () {
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])
        ->name('verification.notice');

    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::post('/logout', LogoutController::class)->name('logout');

    // FR-05: pick a charity when the user belongs to several.
    Route::view('/charities', 'charities')->middleware('verified')->name('charities');
});

// FR-24: Super Admin panel. Everyone else gets a 404 (EnsureSuperAdmin).
Route::middleware(['auth', 'verified', EnsureSuperAdmin::class])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', OverviewController::class)->name('overview');
    Route::get('/charities', Charities::class)->name('charities');
    Route::get('/charities/{tenant}', CharityDetail::class)->whereNumber('tenant')->name('charities.show');
});

// Unknown URLs still pass through the session and SetLocale, so the 404 page is translated.
Route::fallback(fn () => abort(404));
