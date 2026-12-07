<?php

/*
| Campaign updates: Owners/Admins post news on a public campaign (one language is enough), it shows on the
| campaign page newest first, and it can be deleted. Logged in the activity log.
*/

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Campaigns\Models\CampaignUpdate;
use App\Domain\Reporting\Enums\ActivityAction;
use App\Domain\Reporting\Models\Activity;
use App\Domain\Tenancy\Models\Tenant;
use App\Livewire\Tenant\CampaignUpdates;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;

beforeEach(function () {
    Storage::fake(CampaignUpdate::IMAGE_DISK);

    $this->tenant = Tenant::factory()->create(['name' => 'Sawt Charity', 'subdomain' => 'sawt', 'settings' => ['locale' => 'en']]);
    $this->owner = addMember($this->tenant, TenantRole::Owner);
    $this->campaign = asTenant($this->tenant, fn () => Campaign::factory()->published()->create([
        'title' => ['ar' => 'إفطار صائم', 'en' => 'Ramadan meals'],
    ]));
    $this->page = 'http://sawt.amanah.test/donate/'.$this->campaign->id;
});

function updatesPageAs(User $user, Campaign $campaign): Testable
{
    test()->actingAs($user);

    return livewireAsTenant(test()->tenant, CampaignUpdates::class, ['campaign' => $campaign]);
}

it('posts an update with a photo that donors see on the campaign page, in either language', function () {
    updatesPageAs($this->owner, $this->campaign)
        ->set('title.en', 'We delivered 200 food baskets')
        ->set('body.en', "Thank you!\nThe next delivery is on Friday.")
        ->set('image', UploadedFile::fake()->image('baskets.jpg', 1280, 720))
        ->call('post')
        ->assertHasNoErrors()
        ->assertSet('status', 'Your update is on the campaign page.')
        ->assertSet('title.en', '');

    $update = asTenant($this->tenant, fn () => CampaignUpdate::query()->sole());
    Storage::disk(CampaignUpdate::IMAGE_DISK)->assertExists($update->image_path);

    $this->get($this->page)->assertOk()
        ->assertSee('Updates')
        ->assertSee('We delivered 200 food baskets')
        ->assertSee($update->imageUrl());

    // Written only in English: Arabic readers see the English text rather than nothing.
    expect($update->text('title', 'ar'))->toBe('We delivered 200 food baskets');

    $activity = asTenant($this->tenant, fn () => Activity::query()->sole());
    expect($activity->action)->toBe(ActivityAction::CampaignUpdatePosted);
});

it('needs a title and a text in at least one language', function () {
    updatesPageAs($this->owner, $this->campaign)
        ->call('post')
        ->assertHasErrors(['title.en' => 'required_without', 'title.ar' => 'required_without']);

    updatesPageAs($this->owner, $this->campaign)
        ->set('title.ar', 'وصلنا')
        ->call('post')
        ->assertHasErrors(['body.ar' => 'required_with']);

    expect(asTenant($this->tenant, fn () => CampaignUpdate::query()->count()))->toBe(0);
});

it('shows updates newest first and deletes them with their photo', function () {
    [$older, $newer] = asTenant($this->tenant, fn () => [
        CampaignUpdate::factory()->create(['campaign_id' => $this->campaign->id, 'title' => ['en' => 'First week'], 'created_at' => now()->subWeek()]),
        CampaignUpdate::factory()->create(['campaign_id' => $this->campaign->id, 'title' => ['en' => 'Second week'], 'image_path' => 'tenants/1/updates/x.jpg']),
    ]);
    Storage::disk(CampaignUpdate::IMAGE_DISK)->put('tenants/1/updates/x.jpg', 'img');

    $this->get($this->page)->assertSeeInOrder(['Second week', 'First week']);

    updatesPageAs($this->owner, $this->campaign)->call('delete', $newer->id)->assertSet('status', 'The update was deleted.');

    Storage::disk(CampaignUpdate::IMAGE_DISK)->assertMissing('tenants/1/updates/x.jpg');
    $this->get($this->page)->assertSee('First week')->assertDontSee('Second week');
});

it('is for Owners and Admins on public campaigns only', function () {
    $accountant = addMember($this->tenant, TenantRole::Accountant);
    $draft = asTenant($this->tenant, fn () => Campaign::factory()->create());

    $this->actingAs($accountant)->get('http://sawt.amanah.test/campaigns/'.$this->campaign->id.'/updates')->assertForbidden();
    $this->actingAs($this->owner)->get('http://sawt.amanah.test/campaigns/'.$draft->id.'/updates')->assertNotFound();

    asTenant($this->tenant, fn () => $this->campaign->transitionTo(CampaignStatus::Completed));
    $this->actingAs($this->owner)->get('http://sawt.amanah.test/campaigns/'.$this->campaign->id.'/updates')->assertOk()
        ->assertSee('Campaign updates');
});

it('never deletes another campaign’s update', function () {
    $otherCampaign = asTenant($this->tenant, fn () => Campaign::factory()->published()->create());
    $foreign = asTenant($this->tenant, fn () => CampaignUpdate::factory()->create(['campaign_id' => $otherCampaign->id]));

    expect(fn () => updatesPageAs($this->owner, $this->campaign)->call('delete', $foreign->id))
        ->toThrow(ModelNotFoundException::class);

    expect(asTenant($this->tenant, fn () => CampaignUpdate::query()->whereKey($foreign->id)->exists()))->toBeTrue();
});

it('posts through the real Livewire endpoint on the subdomain', function () {
    $this->actingAs($this->owner);

    $snapshot = livewireSnapshot('http://sawt.amanah.test/campaigns/'.$this->campaign->id.'/updates');
    livewireUpdate('http://sawt.amanah.test', $snapshot, 'post', [
        'title.en' => 'Halfway there',
        'body.en' => 'We reached half of our goal.',
    ])->assertOk();

    expect(asTenant($this->tenant, fn () => CampaignUpdate::query()->sole()->text('title')))->toBe('Halfway there');
});
