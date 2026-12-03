<?php

/*
| Error pages: branded, bilingual, and safe to render when things are broken.
*/

use App\Domain\Tenancy\Models\Tenant;

it('shows a friendly 404 for an unknown charity', function () {
    $this->get('http://nobody.amanah.test/')
        ->assertNotFound()
        ->assertSee('Page not found')
        ->assertSee('<html lang="en" dir="ltr">', false);
});

it('shows a friendly 403 for a suspended charity', function () {
    Tenant::factory()->suspended()->create(['subdomain' => 'closed']);

    $this->get('http://closed.amanah.test/')
        ->assertForbidden()
        ->assertSee('This charity is suspended');
});

it('shows error pages in the visitor\'s chosen language', function () {
    $this->get('http://amanah.test/locale/ar');

    $this->get('http://amanah.test/no-such-page')
        ->assertNotFound()
        ->assertSee('<html lang="ar" dir="rtl">', false)
        ->assertSee('الصفحة غير موجودة');
});

it('shows a charity\'s unknown pages in the charity\'s language', function () {
    Tenant::factory()->create(['subdomain' => 'sawt', 'settings' => ['locale' => 'ar']]);

    $this->get('http://sawt.amanah.test/no-such-page')
        ->assertNotFound()
        ->assertSee('<html lang="ar" dir="rtl">', false);
});

it('renders every error page without a tenant, user or session', function (int $code) {
    $html = view('errors.'.$code)->render();

    expect($html)->toContain('>'.$code.'<');
})->with([403, 404, 419, 429, 500, 503]);

it('gives Livewire pages translated messages for failed actions', function () {
    $this->get('http://amanah.test/locale/ar');

    $this->get('http://amanah.test/login')
        ->assertSee('data-debug=', false)
        ->assertSee('حدث خطأ ما. يرجى المحاولة مرة أخرى.', false);
});
