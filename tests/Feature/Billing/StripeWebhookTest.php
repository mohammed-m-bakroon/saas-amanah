<?php

/*
| Stripe webhooks keep the local subscription in sync (FR-06 → FR-08). They arrive on
| the central domain with no charity bound; the controller binds the customer's charity.
*/

use App\Domain\Billing\Models\Subscription;
use App\Domain\Tenancy\Models\Tenant;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['subdomain' => 'sawt', 'trial_ends_at' => now()->addDays(5)]);
    $this->tenant->forceFill(['stripe_id' => 'cus_sawt'])->save();
    $this->other = Tenant::factory()->create(['subdomain' => 'fajr']);
});

/**
 * A Stripe subscription object, as sent in customer.subscription.* events.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function stripeSubscription(string $product = 'amanah_pro', array $overrides = []): array
{
    return array_merge([
        'id' => 'sub_1',
        'object' => 'subscription',
        'customer' => 'cus_sawt',
        'status' => 'active',
        'metadata' => ['type' => 'default'],
        'cancel_at_period_end' => false,
        'items' => ['data' => [[
            'id' => 'si_1',
            'quantity' => 1,
            'price' => ['id' => 'price_'.$product, 'product' => $product],
        ]]],
    ], $overrides);
}

function sawtSubscription(): ?Subscription
{
    return asTenant(test()->tenant, fn () => Subscription::query()->with('items')->first());
}

it('stores a new subscription for the customer\'s charity and ends the free trial', function () {
    stripeWebhook('customer.subscription.created', stripeSubscription('amanah_pro'))->assertOk();

    $subscription = sawtSubscription();
    expect($subscription?->tenant_id)->toBe($this->tenant->id)
        ->and($subscription->stripe_status)->toBe('active')
        ->and($subscription->items->first()?->stripe_product)->toBe('amanah_pro')
        ->and($this->tenant->fresh()->trial_ends_at)->toBeNull()
        ->and(asTenant($this->tenant, fn () => $this->tenant->fresh()->currentPlan()?->key))->toBe('pro')
        ->and(Subscription::withoutTenancy()->where('tenant_id', $this->other->id)->exists())->toBeFalse();
});

it('follows plan changes, failed payments and cancellation', function () {
    stripeWebhook('customer.subscription.created', stripeSubscription('amanah_starter'))->assertOk();

    stripeWebhook('customer.subscription.updated', stripeSubscription('amanah_enterprise'))->assertOk();
    expect(sawtSubscription()?->items->first()?->stripe_product)->toBe('amanah_enterprise');

    stripeWebhook('customer.subscription.updated', stripeSubscription('amanah_enterprise', ['status' => 'past_due']))->assertOk();
    expect(sawtSubscription()?->pastDue())->toBeTrue()
        ->and(asTenant($this->tenant, fn () => $this->tenant->fresh()->currentPlan()?->key))->toBe('enterprise');

    $endsAt = now()->addDays(20)->startOfSecond();
    stripeWebhook('customer.subscription.updated', stripeSubscription('amanah_enterprise', ['cancel_at' => $endsAt->getTimestamp()]))->assertOk();
    expect(sawtSubscription()?->onGracePeriod())->toBeTrue()
        ->and(sawtSubscription()?->ends_at?->getTimestamp())->toBe($endsAt->getTimestamp());

    stripeWebhook('customer.subscription.deleted', stripeSubscription('amanah_enterprise', ['status' => 'canceled']))->assertOk();
    expect(sawtSubscription()?->ended())->toBeTrue()
        ->and(asTenant($this->tenant, fn () => $this->tenant->fresh()->currentPlan()))->toBeNull();
});

it('ignores events for customers that are not a charity', function () {
    stripeWebhook('customer.subscription.created', stripeSubscription('amanah_pro', ['customer' => 'cus_unknown']))->assertOk();

    expect(Subscription::withoutTenancy()->count())->toBe(0);
});

it('rejects events without a valid Stripe signature', function () {
    stripeWebhook('customer.subscription.created', stripeSubscription(), secret: 'whsec_wrong')->assertForbidden();

    expect(Subscription::withoutTenancy()->count())->toBe(0);
});

it('only listens on the central domain', function () {
    $this->postJson('http://sawt.amanah.test/stripe/webhook', ['type' => 'customer.subscription.created'])->assertClientError();

    expect(Subscription::withoutTenancy()->count())->toBe(0);
});
