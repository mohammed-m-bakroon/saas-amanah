<?php

namespace App\Http\Controllers\Tenant;

use App\Domain\Donations\Contracts\PaymentGateway;
use App\Domain\Donations\Exceptions\PaymentGatewayError;
use App\Domain\Donations\Models\RecurringDonation;
use App\Domain\Tenancy\TenantManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * FR-16: "stop my monthly gift" from the link in each monthly receipt. The link is signed (the
 * POST goes to the same signed URL), so nobody can stop someone else's gift by changing the id.
 * A confirm page first, so an email scanner opening the link stops nothing.
 */
class RecurringDonationController
{
    public function show(RecurringDonation $recurringDonation, TenantManager $tenants): View
    {
        return view('tenant.recurring-stop', [
            'tenant' => $tenants->current() ?? abort(404),
            'recurring' => $recurringDonation,
            'campaign' => $recurringDonation->campaign()->first(),
        ]);
    }

    public function stop(RecurringDonation $recurringDonation, PaymentGateway $gateway, TenantManager $tenants): RedirectResponse
    {
        $tenant = $tenants->current() ?? abort(404);

        try {
            $gateway->cancelRecurring($tenant, $recurringDonation);
        } catch (PaymentGatewayError $e) {
            report($e);

            return redirect()->to($recurringDonation->stopUrl())
                ->withErrors(['stop' => __('We could not stop your monthly gift right now. Please try again in a few minutes.')]);
        }

        return redirect()->to($recurringDonation->stopUrl())->with('status', 'stopped');
    }
}
