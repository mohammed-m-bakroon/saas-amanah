<?php

/*
| `billing:sync-plans` makes Stripe match config/billing.php (FR-06).
*/

it('creates the products and prices the first time', function () {
    $stripe = fakeStripe([
        'get /v1/products/amanah_starter' => ['status' => 404, 'body' => ['error' => ['type' => 'invalid_request_error', 'message' => 'No such product']]],
        'get /v1/products/amanah_pro' => ['status' => 404, 'body' => ['error' => ['type' => 'invalid_request_error', 'message' => 'No such product']]],
        'get /v1/products/amanah_enterprise' => ['status' => 404, 'body' => ['error' => ['type' => 'invalid_request_error', 'message' => 'No such product']]],
        'post /v1/products' => fn (array $params): array => ['id' => $params['id'], 'object' => 'product'],
        'get /v1/prices' => ['object' => 'list', 'data' => []],
        'post /v1/prices' => ['id' => 'price_new', 'object' => 'price'],
    ]);

    $this->artisan('billing:sync-plans')->assertSuccessful();

    expect($stripe->count('post /v1/products'))->toBe(3)
        ->and($stripe->count('post /v1/prices'))->toBe(6)
        ->and($stripe->sent('post /v1/prices'))->toMatchArray([
            'product' => 'amanah_enterprise',
            'unit_amount' => 99000,
            'currency' => 'usd',
            'recurring' => ['interval' => 'year'],
            'lookup_key' => 'amanah_enterprise_yearly',
            'transfer_lookup_key' => 'true',
        ]);
});

it('keeps unchanged prices and replaces changed ones', function () {
    config(['billing.plans' => ['pro' => ['monthly' => 5900, 'yearly' => 49000, 'limits' => []]]]);

    $stripe = fakeStripe([
        'get /v1/products/amanah_pro' => ['id' => 'amanah_pro', 'object' => 'product'],
        'post /v1/products/amanah_pro' => ['id' => 'amanah_pro', 'object' => 'product'],
        'get /v1/prices' => fn (array $params): array => ['object' => 'list', 'data' => [[
            'id' => 'price_old_'.$params['lookup_keys'][0],
            'object' => 'price',
            'unit_amount' => str_ends_with($params['lookup_keys'][0], 'monthly') ? 4900 : 49000,
            'currency' => 'usd',
            'recurring' => ['interval' => str_ends_with($params['lookup_keys'][0], 'monthly') ? 'month' : 'year'],
        ]]],
        'post /v1/prices' => ['id' => 'price_new', 'object' => 'price'],
        'post /v1/prices/price_old_amanah_pro_monthly' => ['id' => 'price_old_amanah_pro_monthly', 'object' => 'price'],
    ]);

    $this->artisan('billing:sync-plans')->expectsOutputToContain('Unchanged amanah_pro_yearly')->assertSuccessful();

    expect($stripe->count('post /v1/prices'))->toBe(1)
        ->and($stripe->sent('post /v1/prices')['unit_amount'])->toBe(5900)
        ->and($stripe->sent('post /v1/prices/price_old_amanah_pro_monthly'))->toBe(['active' => 'false']); // stripe-php sends booleans as strings
});
