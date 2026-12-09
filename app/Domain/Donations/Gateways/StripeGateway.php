<?php

namespace App\Domain\Donations\Gateways;

use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Actions\RecordDonation;
use App\Domain\Donations\Contracts\PaymentGateway;
use App\Domain\Donations\DonorDetails;
use App\Domain\Donations\Enums\DonationFrequency;
use App\Domain\Donations\Exceptions\PaymentGatewayError;
use App\Domain\Donations\Models\RecurringDonation;
use App\Domain\Donations\Models\WebhookEvent;
use App\Domain\Fundraising\Models\Fundraiser;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Cashier;
use Stripe\Account;
use Stripe\Checkout\Session;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\InvalidRequestException;
use Stripe\Exception\PermissionException;
use Stripe\Invoice;
use Stripe\StripeObject;
use Stripe\Subscription;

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

    public function donationCheckoutUrl(Tenant $tenant, Campaign $campaign, int $amount, DonationFrequency $frequency, string $successUrl, string $cancelUrl, bool $anonymous = false, ?Fundraiser $fundraiser = null): string
    {
        $accountId = $tenant->stripe_account_id ?? throw new PaymentGatewayError('The charity has no Stripe account.');
        $monthly = $frequency === DonationFrequency::Monthly;
        // The donor's choices travel with the payment and come back with it (DonorDetails::from()).
        $metadata = [
            'tenant_id' => (string) $tenant->id,
            'campaign_id' => (string) $campaign->id,
            'frequency' => $frequency->value,
            'anonymous' => $anonymous ? '1' : '0',
            'locale' => app()->getLocale(),
        ];
        if ($fundraiser !== null) {
            // A monthly gift keeps counting toward the page: every invoice reads the subscription's metadata.
            $metadata['fundraiser_id'] = (string) $fundraiser->id;
        }
        $name = __('Donation: :campaign', ['campaign' => $campaign->title]);

        $params = [
            'mode' => $monthly ? 'subscription' : 'payment',
            'line_items' => [[
                'quantity' => 1,
                'price_data' => array_filter([
                    'currency' => strtolower($campaign->currency),
                    'unit_amount' => $amount,
                    'product_data' => ['name' => $name],
                    'recurring' => $monthly ? ['interval' => 'month'] : null,
                ]),
            ]],
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'locale' => 'auto',
            'metadata' => $metadata,
        ];

        $params += $monthly
            ? ['subscription_data' => ['metadata' => $metadata, 'description' => $name]]
            : ['submit_type' => 'donate', 'payment_intent_data' => ['metadata' => $metadata, 'description' => $name]];

        try {
            // Direct charge: the session lives on the charity's account, so the money is the charity's.
            $session = $this->quietly(fn () => Cashier::stripe()->checkout->sessions->create($params, ['stripe_account' => $accountId]));
        } catch (ApiErrorException $e) {
            throw PaymentGatewayError::from($e);
        }

        return (string) $session->url;
    }

    /**
     * Turn a stored Connect event into donations. The event only says what happened: the session,
     * invoice or subscription is read again from the charity's account, and must name this charity.
     * Runs with the charity bound (ProcessDonationEvent).
     *
     * @throws PaymentGatewayError
     */
    public function processDonationEvent(WebhookEvent $event, Tenant $tenant): void
    {
        $object = $event->payload['data']['object'] ?? [];
        $id = is_array($object) && is_string($object['id'] ?? null) ? $object['id'] : null;

        if ($id === null || $tenant->stripe_account_id === null) {
            return;
        }

        $options = ['stripe_account' => $tenant->stripe_account_id];
        $stripe = Cashier::stripe();

        try {
            match ($event->type) {
                'checkout.session.completed', 'checkout.session.async_payment_succeeded' => $this->checkoutCompleted(
                    $this->quietly(fn () => $stripe->checkout->sessions->retrieve($id, [], $options)), $tenant),
                'invoice.paid' => $this->invoicePaid(
                    $this->quietly(fn () => $stripe->invoices->retrieve($id, [], $options)), $tenant, $options),
                'customer.subscription.deleted' => $this->subscriptionEnded(
                    $this->quietly(fn () => $stripe->subscriptions->retrieve($id, [], $options))),
                default => null,
            };
        } catch (ApiErrorException $e) {
            throw PaymentGatewayError::from($e);
        }
    }

    /**
     * The donor is back on the thanks page: read their Checkout Session from the charity's account
     * and record it now, so the gift shows even if the webhook is late or lost. The same Stripe
     * references are used as by the webhook, so nothing is counted twice.
     *
     * @throws PaymentGatewayError
     */
    public function confirmCheckout(Tenant $tenant, string $sessionId): void
    {
        if ($tenant->stripe_account_id === null) {
            return;
        }

        $options = ['stripe_account' => $tenant->stripe_account_id];
        $stripe = Cashier::stripe();

        try {
            $session = $this->quietly(fn () => $stripe->checkout->sessions->retrieve($sessionId, [], $options));
            $this->checkoutCompleted($session, $tenant);

            // Monthly gift: the first month is the session's invoice.
            $invoiceId = is_object($session->invoice) ? $session->invoice->id : $session->invoice;
            if ($session->mode === 'subscription' && is_string($invoiceId)) {
                $invoice = $this->quietly(fn () => $stripe->invoices->retrieve($invoiceId, [], $options));
                if ($invoice->status === 'paid') {
                    $this->invoicePaid($invoice, $tenant, $options);
                }
            }
        } catch (ApiErrorException $e) {
            throw PaymentGatewayError::from($e);
        }
    }

    /**
     * One-time gift: recorded now. Monthly gift: the recurring row is created; each month's money
     * arrives as invoice.paid.
     */
    private function checkoutCompleted(Session $session, Tenant $tenant): void
    {
        $campaign = $this->campaignFrom($session->metadata, $tenant);
        if ($campaign === null) {
            return;
        }

        $donor = DonorDetails::from($session->customer_details?->name, $session->customer_details?->email, $session->metadata);

        if ($session->mode === 'payment' && $session->payment_status === 'paid') {
            app(RecordDonation::class)->handle($campaign, (int) $session->amount_total, strtoupper((string) $session->currency),
                DonationFrequency::Once, $session->id, $donor, fundraiser: $this->fundraiserFrom($session->metadata, $campaign));
        }

        if ($session->mode === 'subscription' && is_string($session->subscription)) {
            $this->recurringFor($session->subscription, $campaign, (int) $session->amount_total, (string) $session->currency,
                $donor, is_string($session->customer) ? $session->customer : null);
        }
    }

    /**
     * A monthly gift was paid (the first month too).
     *
     * @param  array{stripe_account: string}  $options
     */
    private function invoicePaid(Invoice $invoice, Tenant $tenant, array $options): void
    {
        // Older API versions: invoice.subscription; since 2025-03-31: invoice.parent.subscription_details.subscription.
        $subscriptionId = $invoice->subscription ?? $invoice->parent->subscription_details->subscription ?? null;
        $subscriptionId = is_object($subscriptionId) ? $subscriptionId->id : $subscriptionId;

        if (! is_string($subscriptionId) || (int) $invoice->amount_paid <= 0) {
            return;
        }

        $subscription = $this->quietly(fn () => Cashier::stripe()->subscriptions->retrieve($subscriptionId, [], $options));
        $campaign = $this->campaignFrom($subscription->metadata, $tenant);
        if ($campaign === null) {
            return;
        }

        $donor = DonorDetails::from($invoice->customer_name, $invoice->customer_email, $subscription->metadata);
        $recurring = $this->recurringFor($subscriptionId, $campaign, (int) $invoice->amount_paid, (string) $invoice->currency,
            $donor, is_string($invoice->customer) ? $invoice->customer : null);

        $paidAt = $invoice->status_transitions->paid_at ?? null;

        app(RecordDonation::class)->handle($campaign, (int) $invoice->amount_paid, strtoupper((string) $invoice->currency),
            DonationFrequency::Monthly, $invoice->id, $donor, $recurring,
            is_int($paidAt) ? Carbon::createFromTimestamp($paidAt) : null,
            $this->fundraiserFrom($subscription->metadata, $campaign));
    }

    private function subscriptionEnded(Subscription $subscription): void
    {
        if ($subscription->status !== 'canceled') {
            return;
        }

        RecurringDonation::query()->where('stripe_subscription_id', $subscription->id)->first()?->markCancelled();
    }

    /**
     * The donor pressed "stop my monthly gift" (FR-16). Cancelled at once on the charity's account;
     * a gift Stripe no longer has (already cancelled there) is simply marked stopped here.
     *
     * @throws PaymentGatewayError
     */
    public function cancelRecurring(Tenant $tenant, RecurringDonation $recurring): void
    {
        if (! $recurring->isActive()) {
            return;
        }

        if ($tenant->stripe_account_id !== null) {
            $options = ['stripe_account' => $tenant->stripe_account_id];
            $subscriptionId = $recurring->stripe_subscription_id;

            try {
                $this->quietly(fn () => Cashier::stripe()->subscriptions->cancel($subscriptionId, [], $options));
            } catch (InvalidRequestException $e) {
                // "No such subscription" or "already canceled": nothing left to stop at Stripe.
                if ($e->getStripeCode() !== 'resource_missing' && ! str_contains($e->getMessage(), 'canceled')) {
                    throw PaymentGatewayError::from($e);
                }
            } catch (ApiErrorException $e) {
                throw PaymentGatewayError::from($e);
            }
        }

        $recurring->markCancelled();
    }

    /**
     * The campaign named in the metadata, only when the metadata names this charity too.
     */
    private function campaignFrom(?StripeObject $metadata, Tenant $tenant): ?Campaign
    {
        if ($metadata === null || (string) ($metadata['tenant_id'] ?? '') !== (string) $tenant->id) {
            return null;
        }

        $campaignId = $metadata['campaign_id'] ?? null;

        return is_numeric($campaignId) ? Campaign::query()->find((int) $campaignId) : null;
    }

    /**
     * The supporter's page named in the metadata, only when it is a page of that campaign. A page in any
     * status counts: the gift was made on it, even if the charity hid it since.
     */
    private function fundraiserFrom(?StripeObject $metadata, Campaign $campaign): ?Fundraiser
    {
        $fundraiserId = $metadata['fundraiser_id'] ?? null;

        return is_numeric($fundraiserId)
            ? Fundraiser::query()->where('campaign_id', $campaign->id)->find((int) $fundraiserId)
            : null;
    }

    private function recurringFor(string $subscriptionId, Campaign $campaign, int $amount, string $currency, DonorDetails $donor, ?string $customerId): RecurringDonation
    {
        $values = [
            'campaign_id' => $campaign->id,
            'amount' => $amount,
            'currency' => strtoupper($currency),
            'donor_name' => $donor->name,
            'donor_email' => $donor->email,
            'is_anonymous' => $donor->anonymous,
            'locale' => $donor->locale,
            'stripe_customer_id' => $customerId,
        ];

        try {
            return RecurringDonation::query()->firstOrCreate(['stripe_subscription_id' => $subscriptionId], $values);
        } catch (UniqueConstraintViolationException) {
            return RecurringDonation::query()->where('stripe_subscription_id', $subscriptionId)->firstOrFail();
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
