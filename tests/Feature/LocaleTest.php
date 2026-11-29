<?php

/*
| NFR-07: AR/EN with RTL layout.
*/

use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;

it('renders the platform in English, left to right, by default', function () {
    $this->get('http://amanah.test/')
        ->assertOk()
        ->assertSee('<html lang="en" dir="ltr">', false);
});

it('switches to Arabic and renders right to left', function () {
    $this->from('http://amanah.test/')->get('http://amanah.test/locale/ar')
        ->assertRedirect('http://amanah.test/')
        ->assertSessionHas('locale', 'ar');

    $this->get('http://amanah.test/')
        ->assertSee('<html lang="ar" dir="rtl">', false)
        ->assertSee('سجّل جمعيتك');
});

it('rejects unsupported languages', function () {
    $this->get('http://amanah.test/locale/fr')->assertNotFound();
});

it('remembers the choice on the signed-in user', function () {
    $user = User::factory()->create(['locale' => 'en']);

    $this->actingAs($user)->get('http://amanah.test/locale/ar');

    expect($user->fresh()->locale)->toBe('ar');
});

it('uses the signed-in user\'s language', function () {
    $this->actingAs(User::factory()->create(['locale' => 'ar']))
        ->get('http://amanah.test/')
        ->assertSee('dir="rtl"', false);
});

it('uses the charity\'s default language on its site', function () {
    Tenant::factory()->create(['subdomain' => 'sawt', 'settings' => ['locale' => 'ar']]);
    Tenant::factory()->create(['subdomain' => 'fajr', 'settings' => ['locale' => 'en']]);

    $this->get('http://sawt.amanah.test/')->assertSee('<html lang="ar" dir="rtl">', false);
    $this->get('http://fajr.amanah.test/')->assertSee('<html lang="en" dir="ltr">', false);
});

it('lets a visitor override the charity\'s default language', function () {
    Tenant::factory()->create(['subdomain' => 'sawt', 'settings' => ['locale' => 'ar']]);

    $this->get('http://sawt.amanah.test/locale/en');

    $this->get('http://sawt.amanah.test/')->assertSee('<html lang="en" dir="ltr">', false);
});

it('falls back to the app language when a charity has an unknown locale', function () {
    $tenant = Tenant::factory()->make(['settings' => ['locale' => 'xx']]);

    expect($tenant->locale())->toBe('en');
});
