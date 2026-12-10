<?php

use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\MyFundraisersController;
use App\Http\Controllers\Platform\AdminActivityController;
use App\Http\Controllers\Platform\CharityExportController;
use App\Http\Controllers\Platform\DonationsController;
use App\Http\Controllers\Platform\InspectionController;
use App\Http\Controllers\Platform\OverviewController;
use App\Http\Controllers\Platform\SystemHealthController;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Livewire\Auth\Join;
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
    // Supporters (peer-to-peer fundraisers): an account without a charity.
    Route::get('/join', Join::class)->name('join');
    Route::get('/login', Login::class)->name('login');
});

Route::middleware('auth')->group(function () {
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])
        ->name('verification.notice');

    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:email-verification'])
        ->name('verification.verify');

    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:email-verification')
        ->name('verification.send');

    Route::post('/logout', LogoutController::class)->name('logout');

    // FR-05: pick a charity when the user belongs to several.
    Route::view('/charities', 'charities')->middleware('verified')->name('charities');

    // Peer-to-peer: a supporter's own pages across every charity.
    Route::get('/my-fundraisers', MyFundraisersController::class)->middleware('verified')->name('my-fundraisers');
});

// FR-24: Super Admin panel. Everyone else gets a 404 (EnsureSuperAdmin).
Route::middleware(['auth', 'verified', EnsureSuperAdmin::class])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', OverviewController::class)->name('overview');
    Route::get('/charities', Charities::class)->name('charities');
    Route::get('/charities/{tenant}', CharityDetail::class)->whereNumber('tenant')->name('charities.show');

    Route::get('/charities/export', CharityExportController::class)->middleware('throttle:admin-export')->name('charities.export');
    Route::get('/donations', DonationsController::class)->name('donations');
    Route::get('/health', SystemHealthController::class)->name('health');
    Route::post('/health/jobs/{job}/retry', [SystemHealthController::class, 'retry'])
        ->where('job', '[A-Za-z0-9-]+')->middleware('throttle:admin-retry')->name('health.retry');
    Route::get('/activity', AdminActivityController::class)->name('activity');

    // Open a charity's dashboard read-only, and leave it (the button sits on the charity's subdomain).
    Route::post('/charities/{tenant}/view', [InspectionController::class, 'store'])->whereNumber('tenant')->name('charities.inspect');
    Route::delete('/view', [InspectionController::class, 'destroy'])->name('inspect.stop');
});

// Unknown URLs still pass through the session and SetLocale, so the 404 page is translated.
Route::fallback(fn () => abort(404));
