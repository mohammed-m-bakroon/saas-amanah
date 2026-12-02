<?php

namespace App\Domain\Donations\Gateways;

use App\Domain\Donations\Contracts\PaymentGateway;
use App\Domain\Donations\Exceptions\PaymentGatewayError;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Cashier;
use Stripe\Account;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\PermissionException;

/**
 * FR-19 with Stripe Connect. Each charity gets its own Stripe account with the full Stripe
 * Dashboard: donations are direct charges on that account, the charity pays Stripe's fees and
 * handles refunds and payouts, and Stripe (not Amanah) covers losses. Stripe hosts the onboarding.
 */
final class StripeGateway implements PaymentGateway
{
    public function onboardingUrl(Tenant $tenant, User $owner, string $returnUrl, string $refreshUrl): string
    {
        try {
            $accountId = $this->accountFor($tenant, $owner);

            return $this->quietly(fn () => Cashier::stripe()->accountLinks->create([
                'account' => $accountId,
                'type' => 'account_onboarding',
                'return_url' => $returnUrl,
                'refresh_url' => $refreshUrl,
            ])->url);
        } catch (ApiErrorException $e) {
            throw PaymentGatewayError::from($e);
        }
    }

    public function syncAccount(Tenant $tenant): void
    {
        if ($tenant->stripe_account_id === null) {
            return;
        }

        try {
            $accountId = $tenant->stripe_account_id;
            $this->applyAccount($tenant, $this->quietly(fn () => Cashier::stripe()->accounts->retrieve($accountId)));
        } catch (PermissionException) {
            // The charity disconnected Amanah in its Stripe Dashboard: it has to connect again.
            $tenant->forceFill([
                'stripe_account_id' => null,
                'stripe_details_submitted' => false,
                'stripe_charges_enabled' => false,
                'stripe_payouts_enabled' => false,
            ])->save();
        } catch (ApiErrorException $e) {
            throw PaymentGatewayError::from($e);
        }
    }

    /**
     * Store what Stripe says about the account.
     */
    private function applyAccount(Tenant $tenant, Account $account): void
    {
        $tenant->forceFill([
            'stripe_details_submitted' => (bool) $account->details_submitted,
            'stripe_charges_enabled' => (bool) $account->charges_enabled,
            'stripe_payouts_enabled' => (bool) $account->payouts_enabled,
        ])->save();
    }

    /**
     * The charity's account, created once. The row lock stops a double click from creating two.
     */
    private function accountFor(Tenant $tenant, User $owner): string
    {
        return DB::transaction(function () use ($tenant, $owner): string {
            $locked = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);

            if ($locked->stripe_account_id !== null) {
                return $tenant->stripe_account_id = $locked->stripe_account_id;
            }

            $account = $this->quietly(fn () => Cashier::stripe()->accounts->create([
                'controller' => [
                    'stripe_dashboard' => ['type' => 'full'],
                    'fees' => ['payer' => 'account'],
                    'losses' => ['payments' => 'stripe'],
                    'requirement_collection' => 'stripe',
                ],
                'email' => $owner->email,
                'business_profile' => ['name' => $tenant->name],
                'metadata' => ['tenant_id' => (string) $tenant->id, 'subdomain' => $tenant->subdomain],
            ]));

            $tenant->forceFill(['stripe_account_id' => $account->id])->save();

            return $account->id;
        });
    }

    /**
     * stripe-php raises Stripe's "Stripe-Notice" response header (e.g. "We recommend Accounts v2") as an
     * E_USER_WARNING, which Laravel turns into an exception during requests. Log the notice instead.
     *
     * @template T
     *
     * @param  callable(): T  $call
     * @return T
     */
    private function quietly(callable $call): mixed
    {
        set_error_handler(function (int $level, string $message): bool {
            Log::info('Stripe notice: '.$message);

            return true;
        }, E_USER_WARNING);

        try {
            return $call();
        } finally {
            restore_error_handler();
        }
    }
}
