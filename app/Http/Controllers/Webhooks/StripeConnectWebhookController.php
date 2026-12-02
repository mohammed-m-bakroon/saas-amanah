<?php

namespace App\Http\Controllers\Webhooks;

use App\Domain\Donations\Contracts\PaymentGateway;
use App\Domain\Donations\Exceptions\PaymentGatewayError;
use App\Domain\Donations\Jobs\ProcessDonationEvent;
use App\Domain\Donations\Models\WebhookEvent;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use Illuminate\Database\UniqueConstraintViolationException;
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

    /** Events stored once and turned into donations by ProcessDonationEvent (FR-15/16). */
    private const DONATION_EVENTS = [
        'checkout.session.completed',
        'checkout.session.async_payment_succeeded',
        'invoice.paid',
        'customer.subscription.deleted',
    ];

    public function __invoke(Request $request, PaymentGateway $gateway): Response
    {
        $event = $this->event($request);

        if ($event === null) {
            return response('Invalid signature.', 400);
        }

        $isAccountEvent = in_array($event->type, self::ACCOUNT_EVENTS, true);
        if (! $isAccountEvent && ! in_array($event->type, self::DONATION_EVENTS, true)) {
            return response('Ignored.');
        }

        $accountId = $event->account ?? ($isAccountEvent ? $event->data->object->id ?? null : null);
        $tenant = is_string($accountId) ? Tenant::query()->where('stripe_account_id', $accountId)->first() : null;

        if ($tenant === null) {
            return response('Unknown account.');
        }

        if (! $isAccountEvent) {
            return $this->queueDonationEvent($event, $accountId, $tenant);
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

    /**
     * NFR-03: store the event once (its Stripe id is unique), answer Stripe, and let a job do the work.
     * A second delivery of an event already processed is acknowledged and dropped here.
     */
    private function queueDonationEvent(Event $event, string $accountId, Tenant $tenant): Response
    {
        try {
            $stored = WebhookEvent::create([
                'stripe_event_id' => $event->id,
                'type' => $event->type,
                'stripe_account_id' => $accountId,
                'payload' => $event->toArray(),
            ]);
        } catch (UniqueConstraintViolationException) {
            $stored = WebhookEvent::query()->where('stripe_event_id', $event->id)->firstOrFail();

            // Done before: drop it. Not done (an earlier attempt failed): try again, recording is idempotent.
            if ($stored->processed_at !== null) {
                return response('Already received.');
            }
        }

        app(TenantManager::class)->runAs($tenant, function () use ($stored): void {
            ProcessDonationEvent::dispatch($stored->id);
        });

        return response('Queued.');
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
