<?php

/*
| The "Site" page: what a charity shows on its public site, and who may change it.
*/

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\SiteContent;
use App\Livewire\Tenant\SiteSettings;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;

beforeEach(function () {
    Storage::fake(SiteContent::COVER_DISK);

    $this->tenant = Tenant::factory()->create(['name' => 'Sawt Charity', 'subdomain' => 'sawt', 'settings' => ['locale' => 'en']]);
    $this->owner = addMember($this->tenant, TenantRole::Owner);
});

function sitePageAs(User $user): Testable
{
    test()->actingAs($user);

    return livewireAsTenant(test()->tenant, SiteSettings::class);
}

describe('access', function () {
    it('opens for owners and admins', function (TenantRole $role) {
        $user = $role === TenantRole::Owner ? $this->owner : addMember($this->tenant, $role);

        $this->actingAs($user)->get('http://sawt.amanah.test/site')->assertOk()->assertSeeLivewire(SiteSettings::class);
    })->with([TenantRole::Owner, TenantRole::Admin]);

    it('is forbidden to accountants and hidden from their menu', function () {
        $accountant = addMember($this->tenant, TenantRole::Accountant);

        $this->actingAs($accountant)->get('http://sawt.amanah.test/site')->assertForbidden();
        $this->actingAs($accountant)->get('http://sawt.amanah.test/dashboard')->assertDontSee('http://sawt.amanah.test/site');
    });
});

describe('saving', function () {
    it('saves texts, numbers, contact, links and section order', function () {
        sitePageAs($this->owner)
            ->set('headline.ar', 'كسوة لكل أسرة')
            ->set('headline.en', 'Warm clothes for every family')
            ->set('about.ar', 'نحن جمعية.')
            ->set('about.en', 'We are a charity.')
            ->set('stats.0.value', '1,200')
            ->set('stats.0.label.ar', 'أسرة')
            ->set('stats.0.label.en', 'families helped')
            ->set('phone', '+966 11 123 4567')
            ->set('whatsapp', '+966 50 123 4567')
            ->set('email', 'info@sawt.org')
            ->set('social.instagram', 'https://www.instagram.com/sawt')
            ->set('registrationNumber', ' 1234-RC ')
            ->call('moveDown', 0)           // trust ↔ campaigns
            ->set('sections.5.visible', false) // contact hidden
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('status', 'Your site was updated.');

        $site = $this->tenant->fresh()->site();
        expect($site->text('headline', 'en'))->toBe('Warm clothes for every family')
            ->and($site->text('headline', 'ar'))->toBe('كسوة لكل أسرة')
            ->and($site->stats('en'))->toBe([['value' => '1,200', 'label' => 'families helped']])
            ->and($site->whatsapp())->toBe('966501234567')
            ->and($site->whatsappUrl())->toBe('https://wa.me/966501234567')
            ->and($site->social())->toBe(['instagram' => 'https://www.instagram.com/sawt'])
            ->and($site->registrationNumber())->toBe('1234-RC')
            ->and($site->visibleSections())->toBe(['campaigns', 'trust', 'about', 'impact', 'faq']);
    });

    it('keeps the branding settings when saving the site', function () {
        $this->tenant->mergeSettings(['primary_color' => '#123abc']);

        sitePageAs($this->owner)->set('headline.ar', 'أ')->set('headline.en', 'A')->call('save')->assertHasNoErrors();

        expect($this->tenant->fresh()->primaryColor())->toBe('#123abc');
    });

    it('asks for the other language when only one is filled in', function () {
        sitePageAs($this->owner)
            ->set('headline.en', 'Only English')
            ->set('stats.1.value', '15')
            ->call('save')
            ->assertHasErrors(['headline.ar' => 'required_with', 'stats.1.label.ar' => 'required_with', 'stats.1.label.en' => 'required_with']);
    });

    it('asks for the number when only a label is filled in', function () {
        sitePageAs($this->owner)
            ->set('stats.0.label.ar', 'أسرة')
            ->set('stats.0.label.en', 'families')
            ->call('save')
            ->assertHasErrors(['stats.0.value' => 'required_with']);
    });

    it('accepts everything empty', function () {
        sitePageAs($this->owner)->call('save')->assertHasNoErrors();
    });

    it('rejects social links to the wrong site or without https', function (string $network, string $url) {
        sitePageAs($this->owner)->set("social.$network", $url)->call('save')->assertHasErrors("social.$network");
    })->with([
        'other host' => ['instagram', 'https://evil.example/instagram.com'],
        'look-alike host' => ['facebook', 'https://facebook.com.evil.example/page'],
        'plain http' => ['x', 'http://x.com/sawt'],
        'javascript' => ['youtube', 'javascript:alert(1)'],
        'not a url' => ['tiktok', 'sawt'],
    ]);

    it('rejects bad phone numbers and emails', function () {
        sitePageAs($this->owner)
            ->set('phone', 'call us')
            ->set('whatsapp', '12')
            ->set('email', 'not-an-email')
            ->call('save')
            ->assertHasErrors(['phone', 'whatsapp', 'email'])
            ->assertSeeHtml('aria-describedby="phone-error"')
            ->assertSeeHtml('id="phone-error"')
            ->assertSee('Some fields need your attention.');
    });

    it('shows the other language\'s error under its own input', function () {
        sitePageAs($this->owner)
            ->set('headline.en', 'Only English')
            ->call('save')
            ->assertSeeHtml('id="headline-ar-error"')
            ->assertDontSeeHtml('id="headline-en-error"');
    });

    it('refuses tampered section lists', function () {
        sitePageAs($this->owner)
            ->set('sections.0.key', 'admin')
            ->call('save')
            ->assertHasErrors('sections.0.key');
    });

    it('does not move sections past the ends', function () {
        $page = sitePageAs($this->owner)->call('moveUp', 0)->call('moveDown', 5);

        expect(array_column($page->get('sections'), 'key'))->toBe(SiteContent::SECTIONS);
    });
});

describe('cover photo', function () {
    it('stores a new cover and deletes the old one', function () {
        $this->tenant->mergeSettings(['site' => ['cover_path' => 'tenants/old-cover.jpg']]);
        Storage::disk(SiteContent::COVER_DISK)->put('tenants/old-cover.jpg', 'x');

        sitePageAs($this->owner)
            ->set('cover', UploadedFile::fake()->image('cover.jpg', 1920, 820))
            ->call('save')
            ->assertHasNoErrors();

        $path = $this->tenant->fresh()->site()->coverPath();
        expect($path)->toStartWith("tenants/{$this->tenant->id}/site/");
        Storage::disk(SiteContent::COVER_DISK)->assertExists($path);
        Storage::disk(SiteContent::COVER_DISK)->assertMissing('tenants/old-cover.jpg');
    });

    it('removes the cover', function () {
        $this->tenant->mergeSettings(['site' => ['cover_path' => 'tenants/cover.jpg', 'headline' => ['ar' => 'أ', 'en' => 'A']]]);
        Storage::disk(SiteContent::COVER_DISK)->put('tenants/cover.jpg', 'x');

        sitePageAs($this->owner)->call('removeCover');

        $site = $this->tenant->fresh()->site();
        expect($site->coverPath())->toBeNull()
            ->and($site->text('headline', 'en'))->toBe('A');
        Storage::disk(SiteContent::COVER_DISK)->assertMissing('tenants/cover.jpg');
    });

    it('refuses files that are not images', function () {
        sitePageAs($this->owner)
            ->set('cover', UploadedFile::fake()->create('cover.svg', 10, 'image/svg+xml'))
            ->assertHasErrors('cover');
    });
});

it('saves through the real Livewire endpoint on the subdomain', function () {
    $this->actingAs($this->owner);

    $snapshot = livewireSnapshot('http://sawt.amanah.test/site');
    livewireUpdate('http://sawt.amanah.test', $snapshot, 'save', [
        'headline.ar' => 'كسوة لكل أسرة',
        'headline.en' => 'Warm clothes for every family',
    ])->assertOk();

    expect($this->tenant->fresh()->site()->text('headline', 'en'))->toBe('Warm clothes for every family');
});

describe('stored content is never trusted', function () {
    it('drops bad links, unknown sections and wrong types', function () {
        $site = SiteContent::fromSettings(['site' => [
            'social' => ['instagram' => 'javascript:alert(1)', 'facebook' => 'https://www.facebook.com/sawt', 'myspace' => 'https://myspace.com/x'],
            'sections' => [['key' => 'contact', 'visible' => false], ['key' => 'evil'], ['key' => 'contact', 'visible' => true], 'nonsense'],
            'headline' => 'not an array',
            'email' => 'bad',
            'stats' => [['value' => ['x']], 'junk'],
        ]]);

        expect($site->social())->toBe(['facebook' => 'https://www.facebook.com/sawt'])
            ->and(array_column($site->sections(), 'key'))->toBe(['trust', 'campaigns', 'about', 'impact', 'faq', 'contact'])
            ->and($site->visibleSections())->toBe(['trust', 'campaigns', 'about', 'impact', 'faq'])
            ->and($site->text('headline'))->toBe('')
            ->and($site->email())->toBeNull()
            ->and($site->stats())->toBe([]);
    });
});
