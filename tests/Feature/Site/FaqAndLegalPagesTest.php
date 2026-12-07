<?php

/*
| Questions donors ask (the charity's own, edited on /site, then the standard ones) and the privacy /
| terms pages every charity site has.
*/

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\SiteContent;
use App\Livewire\Tenant\SiteSettings;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['name' => 'Sawt Charity', 'subdomain' => 'sawt', 'settings' => ['locale' => 'en']]);
    $this->owner = addMember($this->tenant, TenantRole::Owner);
});

it('saves the charity’s questions and shows them before the standard ones, in the reader’s language', function () {
    $this->actingAs($this->owner);
    livewireAsTenant($this->tenant, SiteSettings::class)
        ->call('addQuestion')
        ->call('addQuestion')
        ->set('faq.0.question.en', 'Where do you work?')
        ->set('faq.0.question.ar', 'أين تعملون؟')
        ->set('faq.0.answer.en', 'In Riyadh and Jeddah.')
        ->set('faq.0.answer.ar', 'في الرياض وجدة.')
        // The second row stays empty: it is dropped on save.
        ->call('save')
        ->assertHasNoErrors();

    expect($this->tenant->fresh()->site()->rawFaq())->toHaveCount(1);

    $this->get('http://sawt.amanah.test/')->assertOk()
        ->assertSee('Questions donors ask')
        ->assertSeeInOrder(['Where do you work?', 'In Riyadh and Jeddah.', 'Will I get a receipt?', 'How do I stop a monthly gift?']);

    expect($this->tenant->fresh()->site()->faq('ar'))->toBe([['question' => 'أين تعملون؟', 'answer' => 'في الرياض وجدة.']]);
});

it('needs the answer with its question, in both languages', function () {
    $this->actingAs($this->owner);
    livewireAsTenant($this->tenant, SiteSettings::class)
        ->call('addQuestion')
        ->set('faq.0.question.en', 'Where do you work?')
        ->call('save')
        ->assertHasErrors(['faq.0.answer.en', 'faq.0.question.ar']);

    expect($this->tenant->fresh()->site()->rawFaq())->toBe([]);
});

it('adds at most the maximum number of questions', function () {
    $this->actingAs($this->owner);
    $page = livewireAsTenant($this->tenant, SiteSettings::class);
    foreach (range(1, 10) as $ignored) {
        $page->call('addQuestion');
    }

    expect($page->get('faq'))->toHaveCount(SiteContent::MAX_FAQ);
});

it('has privacy and terms pages with the charity’s name and contact, linked from every page', function () {
    $this->tenant->update(['settings' => ['locale' => 'en', 'site' => ['email' => 'info@sawt.org']]]);

    $this->get('http://sawt.amanah.test/privacy')->assertOk()
        ->assertSee('Privacy policy')
        ->assertSee('Sawt Charity runs this site')
        ->assertSee('Write to Sawt Charity at info@sawt.org.')
        ->assertSee('Last updated');

    $this->get('http://sawt.amanah.test/terms')->assertOk()
        ->assertSee('Terms of giving')
        ->assertSee('Refunds are decided by Sawt Charity.');

    $this->get('http://sawt.amanah.test/')->assertOk()
        ->assertSee('http://sawt.amanah.test/privacy')
        ->assertSee('http://sawt.amanah.test/terms');

    $this->get('http://sawt.amanah.test/sitemap.xml')->assertSee('<loc>http://sawt.amanah.test/privacy</loc>', false);
});
