<?php

return [

    /*
    | The platform's own domain. Tenants live on {subdomain}.{central_domain};
    | the bare central domain serves marketing, registration and Super Admin.
    */
    'central_domain' => env('TENANCY_CENTRAL_DOMAIN', 'amanah.test'),

    /*
    | Subdomains a charity may never register (FR-01).
    */
    'reserved_subdomains' => [
        'www', 'app', 'admin', 'demo', 'api', 'mail', 'static', 'assets', 'cdn', 'status', 'help', 'support',
    ],

    /*
    | The demo charity (`demo:seed`): anyone can open its dashboard from the login page, but only
    | to look (ReadOnlyGuard refuses every change). Keep this name in reserved_subdomains.
    */
    'demo_subdomain' => env('TENANCY_DEMO_SUBDOMAIN', 'demo'),

    /*
    | Currencies a charity can collect donations in (FR-03), with the number of
    | minor-unit digits. Money is always stored as integer minor units, so KWD
    | (3 digits) stores 1.000 KWD as 1000 while USD stores 1.00 USD as 100.
    */
    'currencies' => [
        'USD' => 2, 'EUR' => 2, 'GBP' => 2,
        'SAR' => 2, 'AED' => 2, 'QAR' => 2, 'EGP' => 2, 'MAD' => 2, 'TRY' => 2,
        'KWD' => 3, 'BHD' => 3, 'OMR' => 3, 'JOD' => 3,
    ],

    'default_currency' => 'USD',

    /*
    | How long a team invitation link stays valid (FR-04).
    */
    'invitation_expires_days' => 7,

    /*
    | Most addresses one "Send invitations" may contain (spam / mail limits).
    */
    'invitation_batch_limit' => 20,

];
