<?php

namespace App\Domain\Donations\Contracts;

use App\Domain\Donations\Exceptions\PaymentGatewayError;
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
}
