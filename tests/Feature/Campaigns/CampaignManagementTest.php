<?php

/*
| FR-11/FR-12: campaign list, create/edit form, status actions and who may use them.
*/

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Tenancy\Models\Tenant;
use App\Livewire\Tenant\CampaignForm;
use App\Livewire\Tenant\Campaigns;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;

beforeEach(function () {
    Storage::fake(Campaign::IMAGE_DISK);

    $this->tenant = Tenant::factory()->create([
        'name' => 'Sawt Charity',
        'subdomain' => 'sawt',
        'settings' => ['locale' => 'en', 'currency' => 'SAR'],
    ]);
    $this->owner = addMember($this->tenant, TenantRole::Owner);
});

function campaignFor(Tenant $tenant, array $attributes = [], ?CampaignStatus $status = null): Campaign
{
    return asTenant($tenant, function () use ($attributes, $status) {
        $campaign = Campaign::factory()->create($attributes);
        if ($status !== null) {
            $campaign->status = $status;
            $campaign->save();
        }

        return $campaign;
    });
}

function campaignFormAs(User $user, ?Campaign $campaign = null): Testable
{
    test()->actingAs($user);

    return livewireAsTenant(test()->tenant, CampaignForm::class, $campaign ? ['campaign' => $campaign] : []);
}

function fillCampaign(Testable $form, array $overrides = []): Testable
{
    $values = array_merge([
        'title.ar' => 'كسوة الشتاء',
        'title.en' => 'Winter clothes',
        'description.ar' => 'نجمع ملابس الشتاء للأسر المحتاجة.',
        'description.en' => 'We collect winter clothes for families in need.',
        'goal' => '15000',
        'ends_at' => now()->addMonth()->format('Y-m-d'),
    ], $overrides);

    foreach ($values as $field => $value) {
        $form->set($field, $value);
    }

    return $form;
}

describe('access', function () {
    it('shows the list to every member', function (TenantRole $role) {
        campaignFor($this->tenant, ['title' => ['ar' => 'حملة', 'en' => 'Water wells']]);

        $this->actingAs(addMember($this->tenant, $role))
            ->get('http://sawt.amanah.test/campaigns')
            ->assertOk()
            ->assertSeeLivewire(Campaigns::class)
            ->assertSee('Water wells');
    })->with([TenantRole::Owner, TenantRole::Admin, TenantRole::Accountant]);

    it('gives accountants a read-only list', function () {
        campaignFor($this->tenant);

        $this->actingAs(addMember($this->tenant, TenantRole::Accountant))
            ->get('http://sawt.amanah.test/campaigns')
            ->assertDontSee('New campaign')
            ->assertDontSee('Publish');

        $this->get('http://sawt.amanah.test/campaigns/create')->assertForbidden();
    });

    it('forbids accountants to change status', function () {
        $campaign = campaignFor($this->tenant);
        $this->actingAs(addMember($this->tenant, TenantRole::Accountant));

        livewireAsTenant($this->tenant, Campaigns::class)->call('publish', $campaign->id)->assertForbidden();

        expect($campaign->fresh()->status)->toBe(CampaignStatus::Draft);
    });

    it('sends guests to the login page', function () {
        $this->get('http://sawt.amanah.test/campaigns')->assertRedirect('http://amanah.test/login');
    });

    it('does not open another charity\'s campaign', function () {
        $other = campaignFor(Tenant::factory()->create(['subdomain' => 'other']));

        $this->actingAs($this->owner)
            ->get("http://sawt.amanah.test/campaigns/{$other->id}/edit")
            ->assertNotFound();
    });

    it('does not edit completed or archived campaigns', function (CampaignStatus $status) {
        $campaign = campaignFor($this->tenant, status: $status);

        $this->actingAs($this->owner)
            ->get("http://sawt.amanah.test/campaigns/{$campaign->id}/edit")
            ->assertForbidden();
    })->with([CampaignStatus::Completed, CampaignStatus::Archived]);

    it('links to campaigns from the dashboard for every member', function () {
        $this->actingAs(addMember($this->tenant, TenantRole::Accountant))
            ->get('http://sawt.amanah.test/dashboard')
            ->assertSee('http://sawt.amanah.test/campaigns');
    });
});

describe('create and edit', function () {
    it('creates a draft in the charity\'s currency', function () {
        fillCampaign(campaignFormAs($this->owner), ['goal' => '١٥٠٠٠٫٥'])
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect('http://sawt.amanah.test/campaigns');

        $campaign = asTenant($this->tenant, fn () => Campaign::sole());
        expect($campaign->status)->toBe(CampaignStatus::Draft)
            ->and($campaign->currency)->toBe('SAR')
            ->and($campaign->goal_amount)->toBe(1_500_050)
            ->and($campaign->getTranslations('title'))->toEqual(['ar' => 'كسوة الشتاء', 'en' => 'Winter clothes'])
            ->and($campaign->ends_at->format('H:i'))->toBe('23:59');
    });

    it('requires the title and description in both languages', function () {
        fillCampaign(campaignFormAs($this->owner), ['title.en' => '', 'description.ar' => ''])
            ->call('save')
            ->assertHasErrors(['title.en' => 'required', 'description.ar' => 'required']);

        expect(asTenant($this->tenant, fn () => Campaign::count()))->toBe(0);
    });

    it('rejects bad goals', function (string $goal) {
        fillCampaign(campaignFormAs($this->owner), ['goal' => $goal])
            ->call('save')
            ->assertHasErrors('goal');
    })->with(['', '0', '0.00', '-50', 'abc', '10.555', '1234567890']);

    it('rejects an end date in the past', function () {
        fillCampaign(campaignFormAs($this->owner), ['ends_at' => now()->subDay()->format('Y-m-d')])
            ->call('save')
            ->assertHasErrors('ends_at');
    });

    it('allows an open-ended campaign', function () {
        fillCampaign(campaignFormAs($this->owner), ['ends_at' => ''])->call('save')->assertHasNoErrors();

        expect(asTenant($this->tenant, fn () => Campaign::sole()->ends_at))->toBeNull();
    });

    it('loads and updates an existing campaign, keeping its own currency', function () {
        $campaign = campaignFor($this->tenant, ['currency' => 'KWD', 'goal_amount' => 2_500]);

        campaignFormAs($this->owner, $campaign)
            ->assertSet('goal', '2.5')
            ->assertSet('currency', 'KWD')
            ->set('title.en', 'Renamed')
            ->set('goal', '3.125')
            ->call('save')
            ->assertHasNoErrors();

        expect($campaign->fresh()->getTranslation('title', 'en'))->toBe('Renamed')
            ->and($campaign->fresh()->goal_amount)->toBe(3_125);
    });

    it('stores an uploaded image and replaces the old one', function () {
        $campaign = campaignFor($this->tenant, ['image_path' => 'tenants/old.jpg']);
        Storage::disk(Campaign::IMAGE_DISK)->put('tenants/old.jpg', 'old');

        campaignFormAs($this->owner, $campaign)
            ->set('image', UploadedFile::fake()->image('well.jpg', 1600, 900))
            ->call('save')
            ->assertHasNoErrors();

        $path = $campaign->fresh()->image_path;
        expect($path)->toStartWith("tenants/{$this->tenant->id}/campaigns/");
        Storage::disk(Campaign::IMAGE_DISK)->assertExists($path);
        Storage::disk(Campaign::IMAGE_DISK)->assertMissing('tenants/old.jpg');
    });

    it('removes the image', function () {
        $campaign = campaignFor($this->tenant, ['image_path' => 'tenants/well.jpg']);
        Storage::disk(Campaign::IMAGE_DISK)->put('tenants/well.jpg', 'x');

        campaignFormAs($this->owner, $campaign)->call('removeImage');

        expect($campaign->fresh()->image_path)->toBeNull();
        Storage::disk(Campaign::IMAGE_DISK)->assertMissing('tenants/well.jpg');
    });

    it('refuses files that are not images', function () {
        campaignFormAs($this->owner)
            ->set('image', UploadedFile::fake()->create('virus.svg', 10, 'image/svg+xml'))
            ->assertHasErrors('image');
    });
});

function campaignListAs(User $user): Testable
{
    test()->actingAs($user);

    return livewireAsTenant(test()->tenant, Campaigns::class);
}

describe('status actions', function () {
    it('publishes, completes and archives', function () {
        $campaign = campaignFor($this->tenant);
        $list = campaignListAs($this->owner);

        $list->call('publish', $campaign->id)->assertSet('status', 'The campaign is published.');
        expect($campaign->fresh()->status)->toBe(CampaignStatus::Published);

        $list->call('complete', $campaign->id);
        expect($campaign->fresh()->status)->toBe(CampaignStatus::Completed);

        $list->call('archive', $campaign->id);
        expect($campaign->fresh()->status)->toBe(CampaignStatus::Archived);
    });

    it('explains why an ended campaign cannot be published', function () {
        $campaign = campaignFor($this->tenant, ['ends_at' => now()->subDay()]);

        campaignListAs($this->owner)
            ->call('publish', $campaign->id)
            ->assertSet('error', "This campaign's end date has passed. Change the end date before publishing.")
            ->assertSee('Change the end date before publishing.');

        expect($campaign->fresh()->status)->toBe(CampaignStatus::Draft);
    });

    it('deletes drafts with their image, but nothing else', function () {
        $draft = campaignFor($this->tenant, ['image_path' => 'tenants/draft.jpg']);
        Storage::disk(Campaign::IMAGE_DISK)->put('tenants/draft.jpg', 'x');
        $published = campaignFor($this->tenant, status: CampaignStatus::Published);

        $list = campaignListAs($this->owner)->call('delete', $draft->id);

        expect(Campaign::withoutTenancy()->find($draft->id))->toBeNull();
        Storage::disk(Campaign::IMAGE_DISK)->assertMissing('tenants/draft.jpg');

        expect(fn () => $list->call('delete', $published->id))->toThrow(ModelNotFoundException::class);
        expect($published->fresh())->not->toBeNull();
    });

    it('cannot change another charity\'s campaign', function () {
        $other = campaignFor(Tenant::factory()->create(['subdomain' => 'other']));

        expect(fn () => campaignListAs($this->owner)->call('publish', $other->id))
            ->toThrow(ModelNotFoundException::class);
        expect($other->fresh()->status)->toBe(CampaignStatus::Draft);
    });

    it('publishes through the real Livewire endpoint on the subdomain', function () {
        $campaign = campaignFor($this->tenant);
        $this->actingAs($this->owner);

        $snapshot = livewireSnapshot('http://sawt.amanah.test/campaigns');
        livewireUpdate('http://sawt.amanah.test', $snapshot, 'publish', params: [$campaign->id])->assertOk();

        expect($campaign->fresh()->status)->toBe(CampaignStatus::Published);
    });

    it('shows the list in Arabic with Arabic titles', function () {
        campaignFor($this->tenant, ['title' => ['ar' => 'سقيا الماء', 'en' => 'Water wells']]);
        $this->actingAs(addMember($this->tenant, TenantRole::Admin, ['locale' => 'ar']));

        $this->get('http://sawt.amanah.test/campaigns')
            ->assertOk()
            ->assertSee('سقيا الماء')
            ->assertSee('الحملات')
            ->assertDontSee('Water wells');
    });
});
