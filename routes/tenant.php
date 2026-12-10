<?php

use App\Http\Controllers\Tenant\ActivityController;
use App\Http\Controllers\Tenant\DashboardController;
use App\Http\Controllers\Tenant\DonationController;
use App\Http\Controllers\Tenant\ExportController;
use App\Http\Controllers\Tenant\FundraiserController;
use App\Http\Controllers\Tenant\HomeController;
use App\Http\Controllers\Tenant\InvitationController;
use App\Http\Controllers\Tenant\LegalPageController;
use App\Http\Controllers\Tenant\ReceiptController;
use App\Http\Controllers\Tenant\RecurringDonationController;
use App\Http\Controllers\Tenant\SitemapController;
use App\Http\Middleware\EnsureTenantMember;
use App\Http\Middleware\EnsureTenantOnboarded;
use App\Livewire\Tenant\Billing;
use App\Livewire\Tenant\CampaignForm;
use App\Livewire\Tenant\CampaignFundraisers;
use App\Livewire\Tenant\Campaigns;
use App\Livewire\Tenant\CampaignUpdates;
use App\Livewire\Tenant\Donors;
use App\Livewire\Tenant\OnboardingWizard;
use App\Livewire\Tenant\Payments;
use App\Livewire\Tenant\SiteSettings;
use App\Livewire\Tenant\TeamMembers;
use Illuminate\Support\Facades\Route;

/*
| Routes served on {subdomain}.{central_domain}. Every route here runs behind
| ResolveTenant, so a tenant is always bound.
*/

// Public charity site: open campaigns are published ones only (FR-13). Drafts never show.
Route::get('/', HomeController::class)->name('tenant.home');
Route::get('/sitemap.xml', SitemapController::class)->name('tenant.sitemap');
Route::get('/privacy', [LegalPageController::class, 'privacy'])->name('tenant.privacy');
Route::get('/terms', [LegalPageController::class, 'terms'])->name('tenant.terms');

// FR-14 → FR-16: public donation page of a published campaign (guests). Paying happens in Stripe Checkout.
// NFR-04: the routes that call Stripe or send files are rate limited per visitor.
Route::get('/donate/{campaign}', [DonationController::class, 'show'])->name('tenant.donate');
Route::post('/donate/{campaign}', [DonationController::class, 'store'])->middleware('throttle:donation-start')->name('tenant.donate.start');
Route::get('/donate/{campaign}/thanks', [DonationController::class, 'thanks'])->middleware('throttle:donation-thanks')->name('tenant.donate.thanks');

// Peer-to-peer fundraising: a supporter's own page under a campaign. Starting one needs an account (any
// verified user, not a member); giving through a live page works like the campaign page.
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/donate/{campaign}/fundraise', [FundraiserController::class, 'create'])->name('tenant.fundraisers.create');
    Route::post('/donate/{campaign}/fundraise', [FundraiserController::class, 'store'])->middleware('throttle:fundraiser-start')->name('tenant.fundraisers.store');
});
Route::get('/fundraisers/{fundraiser:slug}', [FundraiserController::class, 'show'])->name('tenant.fundraisers.show');
Route::post('/fundraisers/{fundraiser:slug}', [DonationController::class, 'storeForFundraiser'])->middleware('throttle:donation-start')->name('tenant.fundraisers.donate');

// Links from the donor's receipt email (FR-16/17). Signed with no expiry; the POST goes to the same signed URL.
Route::middleware(['signed', 'throttle:donor-links'])->group(function () {
    Route::get('/receipts/{donation}', [ReceiptController::class, 'show'])->name('tenant.receipts.show');
    Route::get('/monthly-gifts/{recurringDonation}/stop', [RecurringDonationController::class, 'show'])->name('tenant.recurring.stop');
    Route::post('/monthly-gifts/{recurringDonation}/stop', [RecurringDonationController::class, 'stop'])->name('tenant.recurring.stop.confirm');
});

// FR-04: link from the invitation email. Signed (host included) and expiring.
Route::middleware(['signed', 'throttle:invitation-links'])->group(function () {
    Route::get('/invitations/{invitation}', [InvitationController::class, 'show'])->name('tenant.invitations.show');
    Route::post('/invitations/{invitation}', [InvitationController::class, 'accept'])->name('tenant.invitations.accept');
});

// Charity dashboard: members only.
Route::middleware(['auth', 'verified', EnsureTenantMember::class])->group(function () {
    // FR-03. Authorization (Owner/Admin) happens in the component.
    Route::get('/onboarding', OnboardingWizard::class)->name('tenant.onboarding');

    Route::middleware(EnsureTenantOnboarded::class)->group(function () {
        Route::get('/dashboard', DashboardController::class)->name('tenant.dashboard');

        // FR-04. Owner/Admin only, checked in the component.
        Route::get('/team', TeamMembers::class)->name('tenant.team');

        // FR-11/12. Every member sees the list; Owner/Admin manage (checked in the components).
        Route::get('/campaigns', Campaigns::class)->name('tenant.campaigns');
        Route::get('/campaigns/create', CampaignForm::class)->name('tenant.campaigns.create');
        Route::get('/campaigns/{campaign}/edit', CampaignForm::class)->name('tenant.campaigns.edit');
        Route::get('/campaigns/{campaign}/updates', CampaignUpdates::class)->name('tenant.campaigns.updates');
        Route::get('/campaigns/{campaign}/fundraisers', CampaignFundraisers::class)->name('tenant.campaigns.fundraisers');

        // FR-20/21: donors and the donations export. Every member, checked in the component / controller.
        Route::get('/donors', Donors::class)->name('tenant.donors');
        Route::get('/exports/{file}', [ExportController::class, 'show'])
            ->where('file', '[a-z0-9-]+\.csv')
            ->middleware(['signed', 'throttle:donor-links'])
            ->name('tenant.exports.show');

        // FR-23: activity log. Owner/Admin, checked in the controller.
        Route::get('/activity', ActivityController::class)->name('tenant.activity');

        // Public site content. Owner/Admin, checked in the component.
        Route::get('/site', SiteSettings::class)->name('tenant.site');

        // FR-06 → FR-08: plan, Checkout, Customer Portal. Owners only, checked in the component.
        Route::get('/billing', Billing::class)->name('tenant.billing');

        // FR-19: connect the charity's Stripe account for donations. Owners only, checked in the component.
        Route::get('/payments', Payments::class)->name('tenant.payments');
    });
});

// Unknown URLs still pass through ResolveTenant and SetLocale, so the 404 page is translated.
Route::fallback(fn () => abort(404));
