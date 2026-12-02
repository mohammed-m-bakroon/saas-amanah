<?php

namespace App\Http\Controllers\Webhooks;

use App\Domain\Donations\Contracts\PaymentGateway;
use App\Domain\Donations\Exceptions\PaymentGatewayError;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Http\Request;
use Stripe\Event;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Exception\UnexpectedValueException;
use Stripe\Webhook;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stripe Connect webhooks (events that happen on the charities' own Stripe accounts), on the
 * central domain. The event only says *that* an account changed: its state is always read again
 * from Stripe, so a forged or replayed event cannot turn donations on.
 *
 * Signed with STRIPE_CONNECT_WEBHOOK_SECRET, or STRIPE_WEBHOOK_SECRET when that is empty (Stripe CLI).
 */
class StripeConnectWebhookController
{
    /** Events after which the account is read again. */
    private const ACCOUNT_EVENTS = ['account.updated', 'account.application.authorized', 'account.application.deauthorized'];

    public function __invoke(Request $request, PaymentGateway $gateway): Response
    {
        $event = $this->event($request);

        if ($event === null) {
            return response('Invalid signature.', 400);
        }

        if (! in_array($event->type, self::ACCOUNT_EVENTS, true)) {
            return response('Ignored.');
        }

        $accountId = $event->account ?? $event->data->object->id ?? null;
        $tenant = is_string($accountId) ? Tenant::query()->where('stripe_account_id', $accountId)->first() : null;

        if ($tenant === null) {
            return response('Unknown account.');
        }

        try {
            $gateway->syncAccount($tenant);
        } catch (PaymentGatewayError $e) {
            report($e);

            // Stripe retries failed deliveries.
            return response('Stripe unavailable.', 500);
        }

        return response('OK.');
    }

    private function event(Request $request): ?Event
    {
        $payload = $request->getContent();
        $secret = config('donations.connect_webhook_secret') ?: config('cashier.webhook.secret');

        try {
            if (! is_string($secret) || $secret === '') {
                return Event::constructFrom(json_decode($payload, true, flags: JSON_THROW_ON_ERROR));
            }

            return Webhook::constructEvent($payload, (string) $request->header('Stripe-Signature'), $secret, (int) config('cashier.webhook.tolerance', 300));
        } catch (SignatureVerificationException|UnexpectedValueException|\JsonException) {
            return null;
        }
    }
}
