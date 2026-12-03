<?php

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Actions\RecordDonation;
use App\Domain\Donations\DonorDetails;
use App\Domain\Donations\Enums\DonationFrequency;
use App\Domain\Donations\Models\Donation;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Stripe\ApiRequestor;
use Tests\Fixtures\FakeStripeClient;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->afterEach(fn () => ApiRequestor::setHttpClient(null))
    ->in('Feature');

/**
 * Bind a tenant for the rest of the test (like ResolveTenant does for a request).
 */
function actingAsTenant(Tenant $tenant): Tenant
{
    app(TenantManager::class)->set($tenant);

    return $tenant;
}

/**
 * Run a callback as a tenant and restore the previous binding afterwards.
 *
 * @template T
 *
 * @param  callable(): T  $callback
 * @return T
 */
function asTenant(Tenant $tenant, callable $callback): mixed
{
    return app(TenantManager::class)->runAs($tenant, $callback);
}

/**
 * A verified user who belongs to the charity with the given role.
 *
 * @param  array<string, mixed>  $attributes
 */
function addMember(Tenant $tenant, TenantRole $role, array $attributes = []): User
{
    $user = User::factory()->create(array_merge(['locale' => 'en'], $attributes));
    $user->tenants()->attach($tenant);
    asTenant($tenant, fn () => $user->assignRole($role->value));

    return $user;
}

/**
 * Livewire::test() for a component that lives on a charity subdomain.
 *
 * Every Livewire::test() call is its own request, and each request ends with the
 * tenant unbound. In the browser ResolveTenant (persistent middleware) binds it
 * again; Livewire::test() skips that middleware, so re-bind it here instead.
 *
 * @param  class-string  $component
 * @param  array<string, mixed>  $params
 */
function livewireAsTenant(Tenant $tenant, string $component, array $params = []): Testable
{
    actingAsTenant($tenant);
    \Livewire\on('snapshot-verified', fn () => actingAsTenant($tenant));

    return Livewire::test($component, $params);
}

/**
 * Submit a plain HTML form the way a browser does: read the first POST form in
 * the page's <main>, keep its hidden inputs (CSRF…), fill the given fields and post to
 * its action. Fails if a field is not in the form, so a missing `name`
 * attribute (the browser would silently drop the value) breaks the test.
 *
 * @param  array<string, string>  $values  input name => value
 */
function submitHtmlForm(string $pageUrl, array $values): TestResponse
{
    $html = (string) test()->get($pageUrl)->assertOk()->getContent();

    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $xpath = new DOMXPath($dom);

    // The page's own form, inside <main> (the header has a Log out form).
    $form = $xpath->query('//main//form[translate(@method, "post", "POST")="POST"]')->item(0);
    if (! $form instanceof DOMElement) {
        throw new RuntimeException('No POST form found on '.$pageUrl);
    }

    $fields = [];
    $names = [];
    foreach ($xpath->query('.//input[@name]|.//textarea[@name]|.//select[@name]', $form) as $input) {
        /** @var DOMElement $input */
        $names[$input->getAttribute('name')] = true;

        // Like a browser: only the checked radio button / checkbox is sent.
        if (in_array(strtolower($input->getAttribute('type')), ['radio', 'checkbox'], true) && ! $input->hasAttribute('checked')) {
            continue;
        }

        $fields[$input->getAttribute('name')] = $input->getAttribute('value');
    }

    foreach (array_keys($values) as $name) {
        expect($names)->toHaveKey($name, message: "The form on {$pageUrl} has no field named \"{$name}\" (missing name attribute?)");
    }

    return test()->post(html_entity_decode($form->getAttribute('action')), array_merge($fields, $values));
}

/**
 * Route every Stripe API call of this test to a fake (see Tests\Fixtures\FakeStripeClient).
 *
 * @param  array<string, array<string, mixed>|callable(array<string, mixed>): array<string, mixed>>  $routes
 */
function fakeStripe(array $routes = []): FakeStripeClient
{
    config(['cashier.secret' => 'sk_test_fake', 'cashier.key' => 'pk_test_fake']);

    $client = new FakeStripeClient($routes);
    ApiRequestor::setHttpClient($client);

    return $client;
}

/**
 * Send a Stripe webhook event to the central domain, signed like Stripe signs it.
 *
 * @param  array<string, mixed>  $object  the event's data.object
 */
function stripeWebhook(string $type, array $object, ?string $secret = 'whsec_test'): TestResponse
{
    config(['cashier.webhook.secret' => 'whsec_test']);

    $payload = (string) json_encode(['id' => 'evt_'.uniqid(), 'object' => 'event', 'type' => $type, 'data' => ['object' => $object]]);
    $timestamp = time();
    $signature = hash_hmac('sha256', "$timestamp.$payload", (string) $secret);

    return test()->call('POST', 'http://amanah.test/stripe/webhook', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => "t=$timestamp,v1=$signature",
    ], content: $payload);
}

/*
| Livewire through the real HTTP endpoint.
|
| Livewire::test() skips /livewire/update and its persistent middleware
| (ResolveTenant, SetLocale, auth...). Use these to test what the browser does.
*/

/**
 * Load a page and return the snapshot of its (first) Livewire component.
 */
function livewireSnapshot(string $pageUrl): string
{
    $html = (string) test()->get($pageUrl)->assertOk()->getContent();

    if (preg_match('/wire:snapshot="([^"]+)"/', $html, $match) !== 1) {
        throw new RuntimeException('No Livewire component found on '.$pageUrl);
    }

    return html_entity_decode($match[1], ENT_QUOTES);
}

/**
 * POST one action to /livewire/update on the given host, like the browser does.
 * An empty $method sends no call at all, like `wire:poll` / `$refresh` (a plain re-render).
 *
 * @param  array<string, mixed>  $updates
 * @param  list<mixed>  $params
 */
function livewireUpdate(string $host, string $snapshot, string $method, array $updates = [], array $params = []): TestResponse
{
    return test()->withHeader('X-Livewire', '1')->postJson(rtrim($host, '/').'/livewire/update', [
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => $updates,
            'calls' => $method === '' ? [] : [['path' => '', 'method' => $method, 'params' => $params]],
        ]],
    ]);
}

/**
 * The component state returned by a /livewire/update response.
 *
 * @return array{snapshot: string, data: array<string, mixed>}
 */
function livewireResult(TestResponse $response): array
{
    $snapshot = (string) $response->json('components.0.snapshot');

    return ['snapshot' => $snapshot, 'data' => json_decode($snapshot, true)['data']];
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

/*
| Donations (Stripe Connect): a Checkout Session as Stripe returns it, and a signed Connect event.
*/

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

/**
 * Record a paid gift the way Stripe's webhook does.
 */
function giveTo(Tenant $tenant, Campaign $campaign, string $reference, int $amount, ?string $email, ?string $name = 'Huda Ali', ?Carbon $paidAt = null, bool $anonymous = false, string $currency = 'SAR'): ?Donation
{
    return asTenant($tenant, fn () => app(RecordDonation::class)->handle($campaign, $amount, $currency, DonationFrequency::Once, $reference,
        new DonorDetails($name, $email, $anonymous), paidAt: $paidAt));
}
