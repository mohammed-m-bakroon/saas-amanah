<?php

/*
| NFR-04: browser security headers on every response.
*/

use App\Domain\Tenancy\Models\Tenant;
use App\Http\Middleware\SecurityHeaders;

it('sends the security headers on platform pages, charity pages and errors', function (string $url) {
    Tenant::factory()->create(['subdomain' => 'sawt']);

    $this->get($url)
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
        ->assertHeaderMissing('Strict-Transport-Security');
})->with([
    'platform home' => 'http://amanah.test/',
    'charity site' => 'http://sawt.amanah.test/',
    'not found' => 'http://amanah.test/no-such-page',
]);

it('turns on HSTS only for HTTPS in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->get('https://amanah.test/login')->assertHeader('Strict-Transport-Security', SecurityHeaders::HSTS);
    $this->get('http://amanah.test/login')->assertHeaderMissing('Strict-Transport-Security');
});
