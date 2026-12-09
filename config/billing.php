<?php

/*
| Charity subscriptions (FR-06 → FR-10). Prices are placeholders until the final
| prices are decided: change them here, then run `sail artisan billing:sync-plans`
| so Stripe gets matching prices.
|
| Stripe objects are found by fixed ids, never by ids copied into .env:
| - product id   = "{product_prefix}_{plan}"            e.g. amanah_pro
| - price lookup = "{product_prefix}_{plan}_{interval}" e.g. amanah_pro_monthly
*/

return [

    /*
    | FR-07: free trial for new charities, no card needed.
    */
    'trial_days' => 14,

    /*
    | Limits that apply during the free trial (a plan key below).
    */
    'trial_plan' => 'pro',

    // FR-10: days a charity keeps working after a failed payment before it becomes read-only.
    'grace_days' => 7,

    /*
    | Billing currency (lowercase ISO 4217, as Stripe expects). Charities are billed in
    | one currency; donations use the charity's own currency.
    */
    'currency' => env('CASHIER_CURRENCY', 'usd'),

    'product_prefix' => env('BILLING_PRODUCT_PREFIX', 'amanah'),

    /*
    | Amounts are integer minor units (cents). A limit of null means unlimited.
    | `features` are on/off: peer_to_peer = supporters may start their own fundraising pages.
    */
    'plans' => [
        'starter' => [
            'monthly' => 1900,
            'yearly' => 19000,
            'limits' => ['active_campaigns' => 3, 'team_members' => 2],
            'features' => ['peer_to_peer' => false],
        ],
        'pro' => [
            'monthly' => 4900,
            'yearly' => 49000,
            'limits' => ['active_campaigns' => 20, 'team_members' => 5],
            'features' => ['peer_to_peer' => true],
        ],
        'enterprise' => [
            'monthly' => 9900,
            'yearly' => 99000,
            'limits' => ['active_campaigns' => null, 'team_members' => null],
            'features' => ['peer_to_peer' => true],
        ],
    ],

];
