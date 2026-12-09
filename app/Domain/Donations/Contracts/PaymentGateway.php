<?php

namespace App\Domain\Donations\Contracts;

use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Enums\DonationFrequency;
use App\Domain\Donations\Exceptions\PaymentGatewayError;
use App\Domain\Donations\Models\RecurringDonation;
use App\Domain\Fundraising\Models\Fundraiser;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;

/**
 * How a charity receives donations. Stripe Connect now (StripeGateway); Tap or HyperPay can be
 * added later for countries Stripe does not serve (e.g. Saudi Arabia) without touching the callers.
 */
interface PaymentGateway
{
    /**
     * Where the Owner goes to connect (or finish connecting) the charity's payment account.
     * Creates the account on first use.
     *
     * @throws PaymentGatewayError
     */
    public function onboardingUrl(Tenant $tenant, User $owner, string $returnUrl, string $refreshUrl): string;

    /**
     * Read the account's state from the gateway and store it on the charity.
     *
     * @throws PaymentGatewayError
     */
    public function syncAccount(Tenant $tenant): void;

    /**
     * Where the donor pays: a hosted checkout on the charity's own account (FR-15/16).
     * `$amount` is in minor units of the campaign's currency. `$anonymous` hides the donor's name
     * on public pages (FR-18). `$fundraiser`: the gift is made on a supporter's fundraising page and counts
     * toward it too.
     *
     * @throws PaymentGatewayError
     */
    public function donationCheckoutUrl(Tenant $tenant, Campaign $campaign, int $amount, DonationFrequency $frequency, string $successUrl, string $cancelUrl, bool $anonymous = false, ?Fundraiser $fundraiser = null): string;

    /**
     * The donor is back from checkout: record the gift now if the provider says it is paid
     * (idempotent with the webhook).
     *
     * @throws PaymentGatewayError
     */
    public function confirmCheckout(Tenant $tenant, string $sessionId): void;

    /**
     * Stop a monthly gift at the provider and mark it stopped (FR-16 cancel link).
     *
     * @throws PaymentGatewayError
     */
    public function cancelRecurring(Tenant $tenant, RecurringDonation $recurring): void;
}
