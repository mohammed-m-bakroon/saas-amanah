<?php

/*
| Donations (Week 6). Donors pay the charity's own Stripe account (Stripe Connect, direct charges,
| "Stripe Dashboard" accounts: the charity handles refunds and payouts, Stripe covers losses).
*/

return [

    // Amanah takes no fee per donation; charities pay the monthly plan. Stripe's own processing fees still apply.
    'application_fee_percent' => 0,

    // Signing secret of the Connect webhook endpoint (/stripe/connect/webhook). Locally the Stripe CLI uses one
    // secret for both endpoints, so this falls back to STRIPE_WEBHOOK_SECRET.
    'connect_webhook_secret' => env('STRIPE_CONNECT_WEBHOOK_SECRET'),

];
