<?php

namespace App\Http\Controllers\Webhooks;

use App\Domain\Billing\Actions\SyncTenantAccess;
use App\Domain\Billing\Notifications\PaymentFailed;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Http\Controllers\WebhookController;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stripe webhooks, on the central domain. Cashier's handlers read and write
 * subscriptions, which are tenant-scoped, so the charity that owns the Stripe
 * customer is bound first. Events for unknown customers are acknowledged and ignored.
 * The signature is checked by Cashier's VerifyWebhookSignature (needs STRIPE_WEBHOOK_SECRET).
 *
 * After every event the charity's access is synced (FR-10), so paying or subscribing
 * lifts read-only mode right away.
 */
class StripeWebhookController extends WebhookController
{
    private ?Tenant $tenant = null;

    public function handleWebhook(Request $request): Response
    {
        $object = json_decode($request->getContent(), true)['data']['object'] ?? [];
        $customerId = $object['customer'] ?? (($object['object'] ?? null) === 'customer' ? ($object['id'] ?? null) : null);

        $tenant = is_string($customerId) ? Cashier::findBillable($customerId) : null;

        if (! $tenant instanceof Tenant) {
            return $this->successMethod();
        }

        $this->tenant = $tenant;

        return app(TenantManager::class)->runAs($tenant, function () use ($request, $tenant): Response {
            $response = parent::handleWebhook($request);

            app(SyncTenantAccess::class)->handle($tenant->refresh());

            return $response;
        });
    }

    /**
     * FR-10: a subscription payment failed. The Owners get an email on every failed attempt, so
     * Stripe's retries double as reminders. The grace period itself follows the subscription status
     * (customer.subscription.updated → past_due), tracked by SyncTenantAccess.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleInvoicePaymentFailed(array $payload): Response
    {
        $tenant = $this->tenant;
        $invoice = $payload['data']['object'] ?? [];
        // Older API versions: invoice.subscription; since 2025-03-31: invoice.parent.subscription_details.subscription.
        $subscriptionId = $invoice['subscription'] ?? $invoice['parent']['subscription_details']['subscription'] ?? null;

        if ($tenant === null || empty($subscriptionId)) {
            return $this->successMethod();
        }

        Notification::send($tenant->owners(), (new PaymentFailed($tenant))->locale($tenant->locale()));

        return $this->successMethod();
    }
}
