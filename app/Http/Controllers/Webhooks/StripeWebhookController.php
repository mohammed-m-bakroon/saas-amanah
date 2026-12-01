<?php

namespace App\Http\Controllers\Webhooks;

use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use Illuminate\Http\Request;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Http\Controllers\WebhookController;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stripe webhooks, on the central domain. Cashier's handlers read and write
 * subscriptions, which are tenant-scoped, so the charity that owns the Stripe
 * customer is bound first. Events for unknown customers are acknowledged and ignored.
 * The signature is checked by Cashier's VerifyWebhookSignature (needs STRIPE_WEBHOOK_SECRET).
 */
class StripeWebhookController extends WebhookController
{
    public function handleWebhook(Request $request): Response
    {
        $object = json_decode($request->getContent(), true)['data']['object'] ?? [];
        $customerId = $object['customer'] ?? (($object['object'] ?? null) === 'customer' ? ($object['id'] ?? null) : null);

        $tenant = is_string($customerId) ? Cashier::findBillable($customerId) : null;

        if (! $tenant instanceof Tenant) {
            return $this->successMethod();
        }

        return app(TenantManager::class)->runAs($tenant, fn (): Response => parent::handleWebhook($request));
    }
}
