<?php

/*
| FR-19: the Owner connects the charity's own Stripe account (Stripe-hosted onboarding, full Stripe
| Dashboard, direct charges, no Amanah fee). The app keeps the account's state in sync from the return
| page and from Connect webhooks, always by asking Stripe again.
*/

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Tenancy\Models\Tenant;
use App\Livewire\Tenant\Payments;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['subdomain' => 'sawt', 'settings' => ['locale' => 'en']]);
    $this->owner = addMember($this->tenant, TenantRole::Owner, ['email' => 'owner@sawt.org']);
    $this->actingAs($this->owner);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function stripeAccount(array $overrides = []): array
{
    return [
        'id' => 'acct_sawt', 'object' => 'account',
        'details_submitted' => false, 'charges_enabled' => false, 'payouts_enabled' => false,
        ...$overrides,
    ];
}

function connectTenant(Tenant $tenant, array $state = []): Tenant
{
    $tenant->forceFill(['stripe_account_id' => 'acct_sawt', ...$state])->save();

    return $tenant;
}

/**
 * Post a signed Stripe Connect event (the CLI signs both endpoints with the same secret).
 *
 * @param  array<string, mixed>  $object
 */
function stripeConnectWebhook(string $type, array $object, ?string $account = 'acct_sawt', string $secret = 'whsec_test'): TestResponse
{
    config(['cashier.webhook.secret' => 'whsec_test']);

    $payload = (string) json_encode(['id' => 'evt_'.uniqid(), 'object' => 'event', 'type' => $type, 'account' => $account, 'data' => ['object' => $object]]);
    $timestamp = time();
    $signature = hash_hmac('sha256', "$timestamp.$payload", $secret);

    return test()->call('POST', 'http://amanah.test/stripe/connect/webhook', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => "t=$timestamp,v1=$signature",
    ], content: $payload);
}

describe('connecting Stripe', function () {
    it('creates the charity’s Stripe account once and sends the Owner to Stripe’s onboarding', function () {
        $stripe = fakeStripe([
            // Stripe adds a notice header to account creation; stripe-php raises it as a PHP warning.
            'post /v1/accounts' => ['status' => 200, 'body' => stripeAccount(), 'headers' => ['Stripe-Notice' => 'We recommend Accounts v2.']],
            'post /v1/account_links' => ['object' => 'account_link', 'url' => 'https://connect.stripe.com/setup/s/acct_sawt/abc'],
            'get /v1/accounts/acct_sawt' => stripeAccount(),
        ]);

        livewireAsTenant($this->tenant, Payments::class)
            ->assertSee('Connect Stripe to accept donations')
            ->call('connect')
            ->assertRedirect('https://connect.stripe.com/setup/s/acct_sawt/abc');

        $account = $stripe->sent('post /v1/accounts');
        expect($account['controller'])->toBe([
            'stripe_dashboard' => ['type' => 'full'],
            'fees' => ['payer' => 'account'],
            'losses' => ['payments' => 'stripe'],
            'requirement_collection' => 'stripe',
        ])
            ->and($account['email'])->toBe('owner@sawt.org')
            ->and($account['metadata'])->toBe(['tenant_id' => (string) $this->tenant->id, 'subdomain' => 'sawt'])
            ->and($stripe->sent('post /v1/account_links'))->toMatchArray([
                'account' => 'acct_sawt',
                'type' => 'account_onboarding',
                'return_url' => 'http://sawt.amanah.test/payments?stripe=return',
                'refresh_url' => 'http://sawt.amanah.test/payments?stripe=refresh',
            ])
            ->and($this->tenant->fresh()->stripe_account_id)->toBe('acct_sawt');

        // Coming back to finish: the same account, a fresh link.
        livewireAsTenant($this->tenant, Payments::class)
            ->assertSee('Finish setting up Stripe')
            ->call('connect')
            ->assertRedirect('https://connect.stripe.com/setup/s/acct_sawt/abc');

        expect($stripe->count('post /v1/accounts'))->toBe(1)
            ->and($stripe->count('post /v1/account_links'))->toBe(2);
    });

    it('works through the real Livewire endpoint', function () {
        fakeStripe([
            'post /v1/accounts' => stripeAccount(),
            'post /v1/account_links' => ['object' => 'account_link', 'url' => 'https://connect.stripe.com/setup/s/acct_sawt/abc'],
        ]);
        livewireUpdate('http://sawt.amanah.test', livewireSnapshot('http://sawt.amanah.test/payments'), 'connect')
            ->assertOk()
            ->assertJsonPath('components.0.effects.redirect', 'https://connect.stripe.com/setup/s/acct_sawt/abc');
    });

    it('says so when Stripe is not available', function () {
        fakeStripe(['post /v1/accounts' => ['status' => 500, 'body' => ['error' => ['type' => 'api_error', 'message' => 'Down']]]]);

        livewireAsTenant($this->tenant, Payments::class)
            ->call('connect')
            ->assertNoRedirect()
            ->assertSee('Stripe is not available right now.');

        expect($this->tenant->fresh()->stripe_account_id)->toBeNull();
    });

    it('is for Owners only', function () {
        $admin = addMember($this->tenant, TenantRole::Admin);

        $this->actingAs($admin)->get('http://sawt.amanah.test/payments')->assertForbidden();
        $this->actingAs($admin)->get('http://sawt.amanah.test/dashboard')->assertDontSee('Connect Stripe to accept donations');
        $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')
            ->assertSee('Connect Stripe to accept donations')
            ->assertSee('http://sawt.amanah.test/payments');
    });
});

describe('back from Stripe', function () {
    it('reads the account again and shows where it stands', function (array $account, string $title) {
        fakeStripe(['get /v1/accounts/acct_sawt' => stripeAccount($account)]);
        connectTenant($this->tenant);

        livewireAsTenant($this->tenant, Payments::class)->assertSee($title);

        expect($this->tenant->fresh()->stripe_details_submitted)->toBe($account['details_submitted'] ?? false);
    })->with([
        'not finished' => [[], 'Finish setting up Stripe'],
        'under review' => [['details_submitted' => true], 'Stripe is checking your details'],
        'ready' => [['details_submitted' => true, 'charges_enabled' => true, 'payouts_enabled' => true], 'Your charity can accept donations'],
    ]);

    it('does not ask Stripe again once donations are on', function () {
        $stripe = fakeStripe();
        connectTenant($this->tenant, ['stripe_details_submitted' => true, 'stripe_charges_enabled' => true, 'stripe_payouts_enabled' => true]);

        livewireAsTenant($this->tenant, Payments::class)
            ->assertSee('Your charity can accept donations')
            ->assertSee('Open Stripe Dashboard')
            ->assertDontSee('Continue setup');

        expect($stripe->requests)->toBe([]);
        $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')->assertDontSee('Connect Stripe to accept donations');
    });

    it('explains an expired setup link', function () {
        fakeStripe(['get /v1/accounts/acct_sawt' => stripeAccount()]);
        connectTenant($this->tenant);

        $this->get('http://sawt.amanah.test/payments?stripe=refresh')->assertOk()
            ->assertSee('The setup link expired.');
    });
});

describe('Connect webhooks', function () {
    it('turns donations on when Stripe approves the account, by asking Stripe', function () {
        $stripe = fakeStripe(['get /v1/accounts/acct_sawt' => stripeAccount(['details_submitted' => true, 'charges_enabled' => true])]);
        connectTenant($this->tenant);

        // The event body claims nothing is enabled: only Stripe's answer counts.
        stripeConnectWebhook('account.updated', stripeAccount())->assertOk();

        expect($stripe->count('get /v1/accounts/acct_sawt'))->toBe(1)
            ->and($this->tenant->fresh()->acceptsDonations())->toBeTrue();
    });

    it('forgets the account when the charity disconnected Amanah in Stripe', function () {
        fakeStripe(['get /v1/accounts/acct_sawt' => ['status' => 403, 'body' => ['error' => ['type' => 'invalid_request_error', 'message' => 'No access.']]]]);
        connectTenant($this->tenant, ['stripe_details_submitted' => true, 'stripe_charges_enabled' => true]);

        stripeConnectWebhook('account.application.deauthorized', ['id' => 'ca_1', 'object' => 'application'])->assertOk();

        expect($this->tenant->fresh())
            ->stripe_account_id->toBeNull()
            ->acceptsDonations()->toBeFalse();
    });

    it('rejects a bad signature and ignores other events and unknown accounts', function () {
        $stripe = fakeStripe();
        connectTenant($this->tenant);

        stripeConnectWebhook('account.updated', stripeAccount(), secret: 'whsec_wrong')->assertStatus(400);
        stripeConnectWebhook('payout.paid', ['id' => 'po_1', 'object' => 'payout'])->assertOk();
        stripeConnectWebhook('account.updated', stripeAccount(['id' => 'acct_other']), account: 'acct_other')->assertOk();

        expect($stripe->requests)->toBe([]);
    });

    it('asks Stripe to retry when it cannot read the account', function () {
        fakeStripe(['get /v1/accounts/acct_sawt' => ['status' => 500, 'body' => ['error' => ['type' => 'api_error', 'message' => 'Down']]]]);
        connectTenant($this->tenant);

        stripeConnectWebhook('account.updated', stripeAccount())->assertStatus(500);
    });
});
