<?php

namespace App\Domain\Donations\Jobs;

use App\Domain\Donations\Gateways\StripeGateway;
use App\Domain\Donations\Models\WebhookEvent;
use App\Domain\Tenancy\TenantManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Turns a stored Stripe Connect event into donations, after the webhook has answered Stripe.
 * Dispatched with the charity bound, so QueueTenancy binds it again here. If Stripe cannot be
 * reached the job is retried; recording is idempotent, so a retry never counts twice.
 */
class ProcessDonationEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900];

    public function __construct(public int $webhookEventId) {}

    public function handle(StripeGateway $gateway, TenantManager $tenants): void
    {
        $event = WebhookEvent::query()->find($this->webhookEventId);
        $tenant = $tenants->current();

        if ($event === null || $event->processed_at !== null || $tenant === null) {
            return;
        }

        $gateway->processDonationEvent($event, $tenant);

        $event->forceFill(['processed_at' => now()])->save();
    }
}
