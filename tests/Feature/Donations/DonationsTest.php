<?php

/*
| FR-14 → FR-16, NFR-03: guests give once or monthly to a published campaign through Stripe Checkout
| on the charity's own account. Donations are recorded only from Stripe's webhook (read again from
| Stripe), each payment exactly once, together with the campaign's raised amount.
*/

use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Enums\DonationFrequency;
use App\Domain\Donations\Models\Donation;
use App\Domain\Donations\Models\RecurringDonation;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Money;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['subdomain' => 'sawt', 'settings' => ['locale' => 'en']]);
    $this->tenant->forceFill(['stripe_account_id' => 'acct_sawt', 'stripe_details_submitted' => true, 'stripe_charges_enabled' => true])->save();
    $this->campaign = asTenant($this->tenant, fn () => Campaign::factory()->published()->create([
        'title' => ['ar' => 'إفطار صائم', 'en' => 'Ramadan meals'],
        'goal_amount' => 1_000_000,
        'currency' => 'SAR',
    ]));
    $this->page = 'http://sawt.amanah.test/donate/'.$this->campaign->id;
});

function raised(Tenant $tenant, Campaign $campaign): int
{
    return asTenant($tenant, fn () => $campaign->fresh()->raised_amount);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function checkoutSession(Tenant $tenant, Campaign $campaign, array $overrides = []): array
{
    return [
        'id' => 'cs_test_1', 'object' => 'checkout.session', 'mode' => 'payment', 'payment_status' => 'paid',
        'amount_total' => 10_000, 'currency' => 'sar', 'customer' => null, 'subscription' => null,
        'customer_details' => ['name' => 'Huda Ali', 'email' => 'huda@example.com'],
        'metadata' => ['tenant_id' => (string) $tenant->id, 'campaign_id' => (string) $campaign->id, 'frequency' => 'once'],
        ...$overrides,
    ];
}

/**
 * A Stripe Connect event for the charity's account, signed like the Stripe CLI does.
 *
 * @param  array<string, mixed>  $object
 */
function donationWebhook(string $type, array $object, string $eventId = 'evt_1'): TestResponse
{
    config(['cashier.webhook.secret' => 'whsec_test']);

    $payload = (string) json_encode(['id' => $eventId, 'object' => 'event', 'type' => $type, 'account' => 'acct_sawt', 'data' => ['object' => $object]]);
    $timestamp = time();

    return test()->call('POST', 'http://amanah.test/stripe/connect/webhook', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => "t=$timestamp,v1=".hash_hmac('sha256', "$timestamp.$payload", 'whsec_test'),
    ], content: $payload);
}

describe('the donation page', function () {
    it('shows a published campaign with the donation form to guests', function () {
        $this->get($this->page)->assertOk()
            ->assertSee('Ramadan meals')
            ->assertSee('Make a donation')
            ->assertSee(Money::formatWhole(100, 'SAR'))
            ->assertSee('Monthly')
            ->assertSeeLivewire('public.campaign-progress');
    });

    it('is linked from the charity home page', function () {
        $this->get('http://sawt.amanah.test/')->assertOk()
            ->assertSee($this->page)
            ->assertSee('Donate');
    });

    it('does not exist for drafts or for another charity’s campaigns', function () {
        $draft = asTenant($this->tenant, fn () => Campaign::factory()->create());
        $other = Tenant::factory()->create(['subdomain' => 'fajr']);
        $foreign = asTenant($other, fn () => Campaign::factory()->published()->create());

        $this->get('http://sawt.amanah.test/donate/'.$draft->id)->assertNotFound();
        $this->get('http://sawt.amanah.test/donate/'.$foreign->id)->assertNotFound();
        $this->post('http://sawt.amanah.test/donate/'.$draft->id, ['amount' => 100, 'frequency' => 'once'])->assertNotFound();
    });

    it('explains when donations are not possible', function () {
        $this->tenant->forceFill(['stripe_charges_enabled' => false])->save();
        $this->get($this->page)->assertSee($this->tenant->name.' is not taking online donations yet')->assertDontSee('name="amount"', false);

        $this->tenant->forceFill(['stripe_charges_enabled' => true])->save();
        asTenant($this->tenant, fn () => $this->campaign->forceFill(['ends_at' => now()->subDay()])->save());
        $this->get($this->page)->assertSee('This campaign has ended.');
    });
});

describe('starting a donation', function () {
    it('sends a one-time gift to Stripe Checkout on the charity’s own account', function () {
        $stripe = fakeStripe(['post /v1/checkout/sessions' => ['id' => 'cs_test_1', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1']]);

        submitHtmlForm($this->page, ['amount' => '250'])
            ->assertStatus(303)
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_1');

        $sent = $stripe->sent('post /v1/checkout/sessions');
        expect($stripe->accountOf('post /v1/checkout/sessions'))->toBe('acct_sawt')
            ->and($sent['mode'])->toBe('payment')
            ->and($sent['submit_type'])->toBe('donate')
            ->and($sent['line_items'][0]['price_data'])->toMatchArray(['currency' => 'sar', 'unit_amount' => '25000'])
            ->and($sent['metadata'])->toBe(['tenant_id' => (string) $this->tenant->id, 'campaign_id' => (string) $this->campaign->id, 'frequency' => 'once'])
            ->and($sent['success_url'])->toBe($this->page.'/thanks?session_id={CHECKOUT_SESSION_ID}')
            ->and($sent['cancel_url'])->toBe($this->page)
            ->and($sent)->not->toHaveKey('application_fee_amount');
    });

    it('starts a monthly gift as a subscription, with a typed amount in Arabic digits', function () {
        $stripe = fakeStripe(['post /v1/checkout/sessions' => ['id' => 'cs_test_2', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_2']]);

        $this->post($this->page, ['amount' => '100', 'custom_amount' => '٧٥', 'frequency' => 'monthly'])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_2');

        $sent = $stripe->sent('post /v1/checkout/sessions');
        expect($sent['mode'])->toBe('subscription')
            ->and($sent['line_items'][0]['price_data'])->toMatchArray(['unit_amount' => '7500', 'recurring' => ['interval' => 'month']])
            ->and($sent['subscription_data']['metadata']['campaign_id'])->toBe((string) $this->campaign->id)
            ->and($sent)->not->toHaveKey('submit_type');
    });

    it('rejects amounts it cannot charge, before calling Stripe', function (array $input, string $field) {
        $stripe = fakeStripe();

        $this->from($this->page)->post($this->page, [...['amount' => '100', 'frequency' => 'once'], ...$input])
            ->assertRedirect($this->page)
            ->assertSessionHasErrors($field);

        expect($stripe->requests)->toBe([]);
    })->with([
        'below the minimum' => [['custom_amount' => '2'], 'amount'],
        'with decimals' => [['custom_amount' => '10.5'], 'amount'],
        'not a number' => [['custom_amount' => 'abc'], 'amount'],
        'above the maximum' => [['custom_amount' => '100001'], 'amount'],
        'unknown frequency' => [['frequency' => 'weekly'], 'frequency'],
    ]);

    it('refuses gifts while the charity cannot take them, and when Stripe is down', function () {
        $this->tenant->forceFill(['stripe_charges_enabled' => false])->save();
        $this->post($this->page, ['amount' => '100', 'frequency' => 'once'])->assertSessionHasErrors('donation');

        $this->tenant->forceFill(['stripe_charges_enabled' => true])->save();
        fakeStripe(['post /v1/checkout/sessions' => ['status' => 500, 'body' => ['error' => ['type' => 'api_error', 'message' => 'Down']]]]);
        $this->post($this->page, ['amount' => '100', 'frequency' => 'once'])
            ->assertRedirect($this->page)
            ->assertSessionHasErrors(['donation' => 'Payments are not available right now. Please try again in a few minutes.']);
    });

    it('thanks the donor and shows the live total', function () {
        $this->get($this->page.'/thanks')->assertOk()
            ->assertSee('Thank you for your donation!')
            ->assertSeeLivewire('public.campaign-progress');
    });
});

describe('back on the thanks page', function () {
    it('records a paid gift right away by asking Stripe, and the later webhook does not count it again', function () {
        $stripe = fakeStripe(['get /v1/checkout/sessions/cs_test_1' => checkoutSession($this->tenant, $this->campaign)]);

        $this->get($this->page.'/thanks?session_id=cs_test_1')->assertOk()
            ->assertSee(e(Money::format(10_000, 'SAR')), false);

        expect(raised($this->tenant, $this->campaign))->toBe(10_000)
            ->and($stripe->accountOf('get /v1/checkout/sessions/cs_test_1'))->toBe('acct_sawt');

        $this->get($this->page.'/thanks?session_id=cs_test_1')->assertOk();
        donationWebhook('checkout.session.completed', ['id' => 'cs_test_1', 'object' => 'checkout.session'])->assertOk();

        expect(asTenant($this->tenant, fn () => Donation::query()->count()))->toBe(1)
            ->and(raised($this->tenant, $this->campaign))->toBe(10_000);
    });

    it('records the first month of a monthly gift', function () {
        fakeStripe([
            'get /v1/checkout/sessions/cs_test_m' => checkoutSession($this->tenant, $this->campaign, ['id' => 'cs_test_m', 'mode' => 'subscription',
                'amount_total' => 5_000, 'subscription' => 'sub_1', 'customer' => 'cus_1', 'invoice' => 'in_1']),
            'get /v1/invoices/in_1' => ['id' => 'in_1', 'object' => 'invoice', 'status' => 'paid', 'amount_paid' => 5_000, 'currency' => 'sar',
                'customer' => 'cus_1', 'customer_name' => 'Huda Ali', 'customer_email' => 'huda@example.com',
                'parent' => ['subscription_details' => ['subscription' => 'sub_1']]],
            'get /v1/subscriptions/sub_1' => ['id' => 'sub_1', 'object' => 'subscription', 'status' => 'active',
                'metadata' => ['tenant_id' => (string) $this->tenant->id, 'campaign_id' => (string) $this->campaign->id]],
        ]);

        $this->get($this->page.'/thanks?session_id=cs_test_m')->assertOk();

        expect(asTenant($this->tenant, fn () => Donation::query()->sole()))
            ->stripe_reference->toBe('in_1')
            ->frequency->toBe(DonationFrequency::Monthly)
            ->and(raised($this->tenant, $this->campaign))->toBe(5_000);
    });

    it('records nothing for unpaid sessions, and never asks Stripe about malformed ids', function () {
        $stripe = fakeStripe(['get /v1/checkout/sessions/cs_test_1' => checkoutSession($this->tenant, $this->campaign, ['payment_status' => 'unpaid'])]);

        $this->get($this->page.'/thanks?session_id=cs_test_1')->assertOk();
        $this->get($this->page.'/thanks?session_id=../../v1/charges')->assertOk();

        expect($stripe->count('get /v1/checkout/sessions/cs_test_1'))->toBe(1)
            ->and($stripe->requests)->toHaveCount(1)
            ->and(raised($this->tenant, $this->campaign))->toBe(0);
    });

    it('still thanks the donor when Stripe cannot be reached', function () {
        fakeStripe(['get /v1/checkout/sessions/cs_test_1' => ['status' => 500, 'body' => ['error' => ['type' => 'api_error', 'message' => 'Down']]]]);

        $this->get($this->page.'/thanks?session_id=cs_test_1')->assertOk()->assertSee('Thank you for your donation!');
    });
});

describe('recording donations from Stripe', function () {
    it('records a paid one-time gift once and raises the campaign total in the same step', function () {
        $stripe = fakeStripe(['get /v1/checkout/sessions/cs_test_1' => checkoutSession($this->tenant, $this->campaign)]);

        donationWebhook('checkout.session.completed', ['id' => 'cs_test_1', 'object' => 'checkout.session'])->assertOk();

        $donation = asTenant($this->tenant, fn () => Donation::query()->sole());
        expect($donation)
            ->amount->toBe(10_000)
            ->currency->toBe('SAR')
            ->frequency->toBe(DonationFrequency::Once)
            ->donor_email->toBe('huda@example.com')
            ->stripe_reference->toBe('cs_test_1')
            ->and(raised($this->tenant, $this->campaign))->toBe(10_000)
            ->and($stripe->accountOf('get /v1/checkout/sessions/cs_test_1'))->toBe('acct_sawt');

        // The same event again, and another event about the same payment: still counted once.
        donationWebhook('checkout.session.completed', ['id' => 'cs_test_1', 'object' => 'checkout.session'])->assertOk()->assertSee('Already received.');
        donationWebhook('checkout.session.async_payment_succeeded', ['id' => 'cs_test_1', 'object' => 'checkout.session'], 'evt_2')->assertOk();

        expect(asTenant($this->tenant, fn () => Donation::query()->count()))->toBe(1)
            ->and(raised($this->tenant, $this->campaign))->toBe(10_000);
    });

    it('trusts Stripe, not the event body: unpaid sessions and other charities’ metadata record nothing', function (array $session) {
        fakeStripe(['get /v1/checkout/sessions/cs_test_1' => checkoutSession($this->tenant, $this->campaign, $session)]);

        donationWebhook('checkout.session.completed', ['id' => 'cs_test_1', 'object' => 'checkout.session', 'payment_status' => 'paid', 'amount_total' => 999_999])->assertOk();

        expect(asTenant($this->tenant, fn () => Donation::query()->count()))->toBe(0)
            ->and(raised($this->tenant, $this->campaign))->toBe(0);
    })->with([
        'not paid yet' => [['payment_status' => 'unpaid']],
        'another charity' => [['metadata' => ['tenant_id' => '999', 'campaign_id' => '1']]],
    ]);

    it('records each month of a monthly gift', function () {
        $subscription = ['id' => 'sub_1', 'object' => 'subscription', 'status' => 'active',
            'metadata' => ['tenant_id' => (string) $this->tenant->id, 'campaign_id' => (string) $this->campaign->id, 'frequency' => 'monthly']];
        $invoice = fn (string $id) => ['id' => $id, 'object' => 'invoice', 'amount_paid' => 5_000, 'currency' => 'sar', 'customer' => 'cus_1',
            'customer_name' => 'Huda Ali', 'customer_email' => 'huda@example.com', 'status_transitions' => ['paid_at' => now()->timestamp],
            'parent' => ['subscription_details' => ['subscription' => 'sub_1']]];
        fakeStripe([
            'get /v1/checkout/sessions/cs_test_m' => checkoutSession($this->tenant, $this->campaign, ['id' => 'cs_test_m', 'mode' => 'subscription',
                'amount_total' => 5_000, 'subscription' => 'sub_1', 'customer' => 'cus_1']),
            'get /v1/subscriptions/sub_1' => $subscription,
            'get /v1/invoices/in_1' => $invoice('in_1'),
            'get /v1/invoices/in_2' => $invoice('in_2'),
        ]);

        // The first invoice can arrive before the checkout event.
        donationWebhook('invoice.paid', ['id' => 'in_1', 'object' => 'invoice'], 'evt_in_1')->assertOk();
        donationWebhook('checkout.session.completed', ['id' => 'cs_test_m', 'object' => 'checkout.session'], 'evt_cs')->assertOk();
        donationWebhook('invoice.paid', ['id' => 'in_2', 'object' => 'invoice'], 'evt_in_2')->assertOk();

        [$recurring, $donations] = asTenant($this->tenant, fn () => [RecurringDonation::query()->sole(), Donation::query()->orderBy('id')->get()]);
        expect($recurring)->stripe_subscription_id->toBe('sub_1')->amount->toBe(5_000)->status->toBe(RecurringDonation::ACTIVE)
            ->and($donations->pluck('stripe_reference')->all())->toBe(['in_1', 'in_2'])
            ->and($donations->every(fn (Donation $d) => $d->frequency === DonationFrequency::Monthly && $d->recurring_donation_id === $recurring->id))->toBeTrue()
            ->and(raised($this->tenant, $this->campaign))->toBe(10_000);
    });

    it('marks a monthly gift as stopped when its subscription ends', function () {
        $recurring = asTenant($this->tenant, fn () => RecurringDonation::factory()->create(['campaign_id' => $this->campaign->id, 'stripe_subscription_id' => 'sub_1']));
        fakeStripe(['get /v1/subscriptions/sub_1' => ['id' => 'sub_1', 'object' => 'subscription', 'status' => 'canceled']]);

        donationWebhook('customer.subscription.deleted', ['id' => 'sub_1', 'object' => 'subscription'])->assertOk();

        expect(asTenant($this->tenant, fn () => $recurring->fresh()))
            ->status->toBe(RecurringDonation::CANCELLED)
            ->cancelled_at->not->toBeNull();
    });

    it('tries again when Stripe could not be reached the first time, still counting once', function () {
        fakeStripe(['get /v1/checkout/sessions/cs_test_1' => ['status' => 500, 'body' => ['error' => ['type' => 'api_error', 'message' => 'Down']]]]);
        $this->withoutExceptionHandling();
        expect(fn () => donationWebhook('checkout.session.completed', ['id' => 'cs_test_1', 'object' => 'checkout.session']))->toThrow(Exception::class);

        fakeStripe(['get /v1/checkout/sessions/cs_test_1' => checkoutSession($this->tenant, $this->campaign)]);
        donationWebhook('checkout.session.completed', ['id' => 'cs_test_1', 'object' => 'checkout.session'])->assertOk();
        donationWebhook('checkout.session.completed', ['id' => 'cs_test_1', 'object' => 'checkout.session'])->assertSee('Already received.');

        expect(raised($this->tenant, $this->campaign))->toBe(10_000);
    });

    it('updates the live total on the public page through the real Livewire endpoint', function () {
        $snapshot = livewireSnapshot($this->page);
        asTenant($this->tenant, fn () => Campaign::query()->whereKey($this->campaign->id)->increment('raised_amount', 25_000));

        // wire:poll sends no method call: a plain re-render.
        $response = livewireUpdate('http://sawt.amanah.test', $snapshot, '')->assertOk();

        expect((string) $response->json('components.0.effects.html'))->toContain(e(Money::format(25_000, 'SAR')));
    });
});
