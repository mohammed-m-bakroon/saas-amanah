<?php

/*
| The Billing page (FR-06 → FR-08): who sees it, what it says about the plan,
| and how it hands over to Stripe Checkout and the Customer Portal.
*/

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Tenancy\Models\Tenant;
use App\Livewire\Tenant\Billing;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['subdomain' => 'sawt', 'settings' => ['locale' => 'en']]);
    $this->owner = addMember($this->tenant, TenantRole::Owner, ['email' => 'owner@sawt.org']);
});

function billingPageAs(User $user): Testable
{
    test()->actingAs($user);

    return livewireAsTenant(test()->tenant, Billing::class);
}

/**
 * A local subscription row, as the webhook would have stored it.
 *
 * @param  array<string, mixed>  $attributes
 */
function subscribeTenant(Tenant $tenant, string $product = 'amanah_starter', array $attributes = []): Subscription
{
    return asTenant($tenant, function () use ($tenant, $product, $attributes): Subscription {
        $tenant->forceFill(['stripe_id' => 'cus_sawt'])->save();

        $subscription = Subscription::create(array_merge([
            'type' => 'default',
            'stripe_id' => 'sub_'.uniqid(),
            'stripe_status' => 'active',
            'stripe_price' => 'price_x',
        ], $attributes));
        $subscription->items()->create(['stripe_id' => 'si_'.uniqid(), 'stripe_product' => $product, 'stripe_price' => 'price_x']);

        return $subscription;
    });
}

/** Stripe answers for a first checkout: price lookup, new customer, Checkout Session. */
function checkoutRoutes(): array
{
    return [
        'get /v1/prices' => fn (array $params): array => ['object' => 'list', 'data' => [
            ['id' => 'price_'.$params['lookup_keys'][0], 'object' => 'price'],
        ]],
        'post /v1/customers' => ['id' => 'cus_new', 'object' => 'customer'],
        'post /v1/checkout/sessions' => ['id' => 'cs_test_1', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1'],
    ];
}

describe('access', function () {
    it('is for owners only', function () {
        $this->actingAs($this->owner)->get('http://sawt.amanah.test/billing')->assertOk()->assertSeeLivewire(Billing::class);
        $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')->assertSee('http://sawt.amanah.test/billing');
    });

    it('is forbidden to admins and accountants and hidden from their menu', function (TenantRole $role) {
        $member = addMember($this->tenant, $role);

        $this->actingAs($member)->get('http://sawt.amanah.test/billing')->assertForbidden();
        $this->actingAs($member)->get('http://sawt.amanah.test/dashboard')->assertDontSee('http://sawt.amanah.test/billing');
    })->with([TenantRole::Admin, TenantRole::Accountant]);
});

describe('what the page says', function () {
    it('counts down the free trial and shows the trial plan limits', function () {
        $this->tenant->update(['trial_ends_at' => now()->addDays(14)]);

        billingPageAs($this->owner)
            ->assertSee('Free trial: 14 days left')
            ->assertSee('Choose Starter')
            ->assertSee('Up to 3 active campaigns')
            ->assertSee('Unlimited team members')
            ->assertDontSee('Current plan');

        expect(asTenant($this->tenant, fn () => $this->tenant->fresh()->currentPlan()?->key))->toBe('pro');
    });

    it('says when the trial has ended', function () {
        $this->tenant->update(['trial_ends_at' => now()->subDay()]);

        billingPageAs($this->owner)->assertSee('Your free trial has ended');
        expect(asTenant($this->tenant, fn () => $this->tenant->fresh()->currentPlan()))->toBeNull();
    });

    it('says when there is no plan at all', function () {
        billingPageAs($this->owner)->assertSee('You do not have a plan yet');
    });

    it('shows the subscribed plan', function () {
        subscribeTenant($this->tenant, 'amanah_starter');

        billingPageAs($this->owner)
            ->assertSee('You are on the Starter plan')
            ->assertSee('Current plan')
            ->assertSee('Switch to Pro')
            ->assertSee('Manage subscription');

        expect(asTenant($this->tenant, fn () => $this->tenant->fresh()->currentPlan()?->key))->toBe('starter');
    });

    it('keeps the plan but warns when a payment failed', function () {
        subscribeTenant($this->tenant, 'amanah_pro', ['stripe_status' => 'past_due']);

        billingPageAs($this->owner)->assertSee('Your last payment failed');
        expect(asTenant($this->tenant, fn () => $this->tenant->fresh()->currentPlan()?->key))->toBe('pro');
    });

    it('shows until when a cancelled plan stays active', function () {
        subscribeTenant($this->tenant, 'amanah_pro', ['ends_at' => now()->addDays(10)]);

        billingPageAs($this->owner)
            ->assertSee('Your Pro plan is cancelled')
            ->assertSee(now()->addDays(10)->translatedFormat('j M Y'));
    });

    it('shows yearly prices', function () {
        billingPageAs($this->owner)
            ->assertSee('$19.00')
            ->set('interval', 'yearly')
            ->assertSee('$190.00')
            ->assertSee('per year')
            ->assertSee('2 months free');
    });
});

describe('choosing a plan', function () {
    it('sends the owner to Stripe Checkout with the remaining trial days', function () {
        $this->tenant->update(['trial_ends_at' => now()->addDays(10)]);
        $stripe = fakeStripe(checkoutRoutes());

        billingPageAs($this->owner)
            ->set('interval', 'yearly')
            ->call('choosePlan', 'pro')
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_1');

        $session = $stripe->sent('post /v1/checkout/sessions');
        expect($stripe->sent('get /v1/prices')['lookup_keys'])->toBe(['amanah_pro_yearly'])
            ->and($stripe->sent('post /v1/customers'))->toMatchArray(['name' => $this->tenant->name, 'email' => 'owner@sawt.org'])
            ->and($session['customer'])->toBe('cus_new')
            ->and($session['mode'])->toBe('subscription')
            ->and($session['line_items'][0]['price'])->toBe('price_amanah_pro_yearly')
            ->and($session['subscription_data']['trial_end'])->toBe($this->tenant->fresh()->trial_ends_at->getTimestamp())
            ->and($session['success_url'])->toBe('http://sawt.amanah.test/billing?checkout=success')
            ->and($this->tenant->fresh()->stripe_id)->toBe('cus_new');
    });

    it('starts without a trial when the trial is over', function () {
        $stripe = fakeStripe(checkoutRoutes());

        billingPageAs($this->owner)->call('choosePlan', 'starter')->assertRedirect();

        expect($stripe->sent('post /v1/checkout/sessions')['subscription_data'] ?? [])->not->toHaveKey('trial_end');
    });

    it('refuses unknown plans without calling Stripe', function () {
        $stripe = fakeStripe();

        billingPageAs($this->owner)->call('choosePlan', 'platinum')->assertNoRedirect()->assertSee('Please choose one of the plans below.');
        expect($stripe->requests)->toBe([]);
    });

    it('explains when Stripe has no price for the plan', function () {
        fakeStripe(['get /v1/prices' => ['object' => 'list', 'data' => []]]);

        billingPageAs($this->owner)->call('choosePlan', 'pro')
            ->assertNoRedirect()
            ->assertSee('Payments are not available right now.');
    });

    it('sends subscribed charities to the portal instead of a second subscription', function () {
        subscribeTenant($this->tenant);
        $stripe = fakeStripe(['post /v1/billing_portal/sessions' => ['id' => 'bps_1', 'object' => 'billing_portal.session', 'url' => 'https://billing.stripe.com/p/session/1']]);

        billingPageAs($this->owner)->call('choosePlan', 'pro')->assertRedirect('https://billing.stripe.com/p/session/1');

        expect($stripe->count('post /v1/checkout/sessions'))->toBe(0)
            ->and($stripe->sent('post /v1/billing_portal/sessions'))->toMatchArray(['customer' => 'cus_sawt', 'return_url' => 'http://sawt.amanah.test/billing']);
    });
});

it('never starts a second subscription while the webhook is late', function () {
    $this->tenant->forceFill(['stripe_id' => 'cus_sawt'])->save();
    $stripe = fakeStripe([
        'get /v1/subscriptions' => ['object' => 'list', 'data' => [['id' => 'sub_paid', 'object' => 'subscription', 'status' => 'active']]],
        'post /v1/billing_portal/sessions' => ['id' => 'bps_1', 'object' => 'billing_portal.session', 'url' => 'https://billing.stripe.com/p/session/1'],
    ]);

    billingPageAs($this->owner)->call('choosePlan', 'pro')->assertRedirect('https://billing.stripe.com/p/session/1');

    expect($stripe->sent('get /v1/subscriptions'))->toMatchArray(['customer' => 'cus_sawt'])
        ->and($stripe->count('post /v1/checkout/sessions'))->toBe(0);
});

it('lets a customer whose old subscription ended subscribe again', function () {
    $this->tenant->forceFill(['stripe_id' => 'cus_sawt'])->save();
    $stripe = fakeStripe(array_merge(checkoutRoutes(), [
        'get /v1/subscriptions' => ['object' => 'list', 'data' => [['id' => 'sub_old', 'object' => 'subscription', 'status' => 'canceled']]],
        'get /v1/customers/cus_sawt' => ['id' => 'cus_sawt', 'object' => 'customer'],
    ]));

    billingPageAs($this->owner)->call('choosePlan', 'pro')->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_1');

    expect($stripe->sent('post /v1/checkout/sessions')['customer'])->toBe('cus_sawt');
});

describe('managing the subscription', function () {
    it('asks to choose a plan before there is a Stripe customer', function () {
        $stripe = fakeStripe();

        billingPageAs($this->owner)->call('manage')->assertNoRedirect()->assertSee('Choose a plan first.');
        expect($stripe->requests)->toBe([]);
    });

    it('explains when Stripe is unreachable', function () {
        $this->tenant->forceFill(['stripe_id' => 'cus_sawt'])->save();
        fakeStripe(['post /v1/billing_portal/sessions' => ['status' => 500, 'body' => ['error' => ['type' => 'api_error', 'message' => 'Down']]]]);

        billingPageAs($this->owner)->call('manage')->assertNoRedirect()->assertSee('Payments are not available right now.');
    });

    it('re-checks the role on every action', function () {
        $admin = addMember($this->tenant, TenantRole::Admin);
        $component = billingPageAs($this->owner);

        $this->actingAs($admin);
        $component->call('manage')->assertForbidden();
    });
});

describe('reminders on the overview', function () {
    it('reminds the owner, and only the owner, before the trial ends', function () {
        $this->tenant->update(['trial_ends_at' => now()->addDays(2)]);

        $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')
            ->assertSee('Your free trial ends in 2 days')
            ->assertSee('Choose a plan');
        $this->actingAs(addMember($this->tenant, TenantRole::Admin))->get('http://sawt.amanah.test/dashboard')
            ->assertDontSee('Your free trial ends');
    });

    it('stays quiet early in the trial', function () {
        $this->tenant->update(['trial_ends_at' => now()->addDays(10)]);

        $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')->assertDontSee('Your free trial');
    });

    it('says when the trial ended without a plan', function () {
        $this->tenant->update(['trial_ends_at' => now()->subDay()]);

        $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')->assertSee('Your free trial has ended');
    });

    it('warns about a failed payment, not about a healthy plan', function () {
        $subscription = subscribeTenant($this->tenant, 'amanah_pro');
        $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')->assertDontSee('Your last payment failed');

        asTenant($this->tenant, fn () => $subscription->update(['stripe_status' => 'past_due']));
        $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')->assertSee('Your last payment failed');
    });
});

it('says thanks after Checkout while the webhook is on its way', function () {
    $this->actingAs($this->owner)
        ->get('http://sawt.amanah.test/billing?checkout=success')
        ->assertSee('Thank you! Your payment went through.');
});

it('starts Checkout through the real Livewire endpoint on the subdomain', function () {
    $this->actingAs($this->owner);
    fakeStripe(checkoutRoutes());

    $snapshot = livewireSnapshot('http://sawt.amanah.test/billing');
    livewireUpdate('http://sawt.amanah.test', $snapshot, 'choosePlan', params: ['starter'])
        ->assertOk()
        ->assertJsonPath('components.0.effects.redirect', 'https://checkout.stripe.com/c/pay/cs_test_1');
});
