<?php

/*
| Peer-to-peer fundraising, part 3: the name shown on a page, the "Top fundraisers" list on the campaign page,
| the email to a supporter when someone gives on their page, "My fundraisers" across charities, and public
| pages in the sitemap.
*/

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Actions\RecordDonation;
use App\Domain\Donations\DonorDetails;
use App\Domain\Donations\Enums\DonationFrequency;
use App\Domain\Donations\Models\Donation;
use App\Domain\Fundraising\Enums\FundraiserStatus;
use App\Domain\Fundraising\Models\Fundraiser;
use App\Domain\Fundraising\Notifications\FundraiserGiftReceived;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(Donation::RECEIPT_DISK);

    $this->tenant = Tenant::factory()->create(['subdomain' => 'sawt', 'name' => 'Sawt Charity', 'settings' => ['locale' => 'en']]);
    $this->tenant->forceFill(['stripe_account_id' => 'acct_sawt', 'stripe_details_submitted' => true, 'stripe_charges_enabled' => true])->save();
    $this->campaign = asTenant($this->tenant, fn () => Campaign::factory()->published()->withFundraising(approval: false)->create([
        'title' => ['ar' => 'كسوة الشتاء', 'en' => 'Winter clothes'],
        'currency' => 'SAR',
    ]));
    $this->campaignPage = 'http://sawt.amanah.test/donate/'.$this->campaign->id;
    $this->supporter = User::factory()->create(['name' => 'Ahmed Ali', 'email' => 'ahmed@example.test', 'locale' => 'en']);
});

/**
 * @param  array<string, mixed>  $attributes  also the not-fillable raised_amount / donations_count
 */
function growthPage(Tenant $tenant, Campaign $campaign, User $user, FundraiserStatus $status = FundraiserStatus::Live, array $attributes = []): Fundraiser
{
    return asTenant($tenant, function () use ($campaign, $user, $status, $attributes): Fundraiser {
        $fundraiser = Fundraiser::factory()->make(['campaign_id' => $campaign->id, 'user_id' => $user->id]);
        $fundraiser->forceFill(['status' => $status, ...$attributes])->save();

        return $fundraiser;
    });
}

function giveOnPage(Fundraiser $fundraiser, string $reference, int $amount, string $email, string $name = 'Huda Ali', bool $anonymous = false): ?Donation
{
    return asTenant(test()->tenant, fn () => app(RecordDonation::class)->handle(test()->campaign, $amount, 'SAR', DonationFrequency::Once, $reference,
        new DonorDetails($name, $email, $anonymous), fundraiser: $fundraiser));
}

describe('the name shown on a page', function () {
    it('shows the chosen name to visitors and keeps the account name for the charity', function () {
        $this->actingAs($this->supporter);

        submitHtmlForm($this->campaignPage.'/fundraise', [
            'display_name' => 'The Ali family',
            'title' => 'Coats for winter',
            'story' => 'Our family gives together.',
            'goal' => '5000',
        ]);

        $page = asTenant($this->tenant, fn () => Fundraiser::query()->sole());
        expect($page->display_name)->toBe('The Ali family')
            ->and($page->slug)->toStartWith('the-ali-family-');

        auth()->logout();
        $this->get('http://sawt.amanah.test/fundraisers/'.$page->slug)->assertOk()
            ->assertSee('A fundraising page by The Ali family for Sawt Charity')
            ->assertDontSee('Ahmed Ali');
    });

    it('uses the account name when the field is left empty', function () {
        $this->actingAs($this->supporter);

        submitHtmlForm($this->campaignPage.'/fundraise', ['display_name' => '  ', 'title' => 'Coats', 'story' => 'Story.', 'goal' => '5000']);

        $page = asTenant($this->tenant, fn () => Fundraiser::query()->sole());
        expect($page->display_name)->toBeNull()
            ->and($page->publicName())->toBe('Ahmed Ali');
    });
});

it('lists the public pages that raised the most on the campaign page', function () {
    growthPage($this->tenant, $this->campaign, User::factory()->create(['name' => 'Second Place']), attributes: ['raised_amount' => 200_00, 'donations_count' => 2]);
    growthPage($this->tenant, $this->campaign, User::factory()->create(['name' => 'First Place']), FundraiserStatus::Closed, ['raised_amount' => 900_00, 'donations_count' => 5]);
    growthPage($this->tenant, $this->campaign, User::factory()->create(['name' => 'Waiting Person']), FundraiserStatus::Pending, ['raised_amount' => 5_000_00]);
    growthPage($this->tenant, $this->campaign, User::factory()->create(['name' => 'Hidden Person']), FundraiserStatus::Hidden, ['raised_amount' => 5_000_00]);
    growthPage($this->tenant, $this->campaign, User::factory()->create(['name' => 'Nothing Yet']));

    $this->get($this->campaignPage)->assertOk()
        ->assertSee('Top fundraisers')
        ->assertSeeInOrder(['First Place', '5 gifts', 'Second Place', '2 gifts'])
        ->assertDontSee('Waiting Person')
        ->assertDontSee('Hidden Person')
        ->assertDontSee('Nothing Yet');
});

it('shows no leaderboard before any page raised money', function () {
    growthPage($this->tenant, $this->campaign, $this->supporter);

    $this->get($this->campaignPage)->assertOk()->assertDontSee('Top fundraisers');
});

describe('the email to the supporter', function () {
    beforeEach(fn () => Notification::fake());

    it('tells the supporter who gave and how far the page has come', function () {
        $page = growthPage($this->tenant, $this->campaign, $this->supporter, attributes: ['goal_amount' => 1_000_00]);

        giveOnPage($page, 'cs_1', 150_00, 'huda@example.test');

        Notification::assertSentTo($this->supporter, FundraiserGiftReceived::class, function (FundraiserGiftReceived $notification) {
            $mail = asTenant($this->tenant, fn () => $notification->toMail($this->supporter));
            $text = implode(' ', [$mail->subject, ...$mail->introLines, ...$mail->outroLines]);

            expect($text)->toContain('Huda Ali gave', 'Winter clothes', '1 gift')
                ->and($mail->actionUrl)->toContain('/fundraisers/');

            return true;
        });
    });

    it('keeps an anonymous donor anonymous', function () {
        $page = growthPage($this->tenant, $this->campaign, $this->supporter);

        giveOnPage($page, 'cs_1', 100_00, 'huda@example.test', anonymous: true);

        Notification::assertSentTo($this->supporter, FundraiserGiftReceived::class, function (FundraiserGiftReceived $notification) {
            $lines = asTenant($this->tenant, fn () => $notification->toMail($this->supporter)->introLines);

            return str_contains($lines[0], 'Anonymous donor') && ! str_contains(implode(' ', $lines), 'Huda');
        });
    });

    it('sends nothing for the supporter’s own gift, a duplicate payment or a gift without a page', function () {
        $page = growthPage($this->tenant, $this->campaign, $this->supporter);

        giveOnPage($page, 'cs_own', 100_00, 'AHMED@example.test', 'Ahmed Ali');
        giveTo($this->tenant, $this->campaign, 'cs_plain', 100_00, 'huda@example.test');
        giveOnPage($page, 'cs_twice', 100_00, 'sara@example.test');
        giveOnPage($page, 'cs_twice', 100_00, 'sara@example.test');

        Notification::assertSentToTimes($this->supporter, FundraiserGiftReceived::class, 1);
    });
});

describe('my fundraisers', function () {
    it('lists the supporter’s pages at every charity, not other people’s', function () {
        $other = Tenant::factory()->create(['subdomain' => 'fajr', 'name' => 'Fajr Relief']);
        $otherCampaign = asTenant($other, fn () => Campaign::factory()->published()->create(['title' => ['ar' => 'مياه', 'en' => 'Clean water']]));

        growthPage($this->tenant, $this->campaign, $this->supporter, attributes: ['title' => 'Coats with Ahmed']);
        growthPage($other, $otherCampaign, $this->supporter, FundraiserStatus::Pending, ['title' => 'Water with Ahmed']);
        growthPage($this->tenant, $this->campaign, User::factory()->create(), attributes: ['title' => 'Someone else’s page']);

        $this->actingAs($this->supporter)->get('http://amanah.test/my-fundraisers')->assertOk()
            ->assertSee('Coats with Ahmed')
            ->assertSee('Sawt Charity')
            ->assertSee('Water with Ahmed')
            ->assertSee('Fajr Relief')
            ->assertSee('Waiting for Fajr Relief to approve it.')
            ->assertSee('http://fajr.amanah.test/fundraisers/', false)
            ->assertDontSee('Someone else’s page');
    });

    it('leaves out pages of suspended charities', function () {
        growthPage($this->tenant, $this->campaign, $this->supporter, attributes: ['title' => 'Coats with Ahmed']);
        $this->tenant->forceFill(['status' => TenantStatus::Suspended])->save();

        $this->actingAs($this->supporter)->get('http://amanah.test/my-fundraisers')->assertOk()
            ->assertDontSee('Coats with Ahmed')
            ->assertSee('You have no fundraising pages yet');
    });

    it('is home for supporters with pages; members keep their dashboard', function () {
        expect($this->supporter->homeUrl())->toBe(route('home'));

        growthPage($this->tenant, $this->campaign, $this->supporter);
        expect($this->supporter->homeUrl())->toBe(route('my-fundraisers'));

        $member = addMember($this->tenant, TenantRole::Owner);
        growthPage($this->tenant, $this->campaign, $member);
        expect($member->homeUrl())->toBe($this->tenant->url('dashboard'));
    });

    it('needs a verified account', function () {
        $this->get('http://amanah.test/my-fundraisers')->assertRedirect();
        $this->actingAs(User::factory()->unverified()->create())->get('http://amanah.test/my-fundraisers')->assertRedirect();
    });
});

it('lists live and closed pages in the sitemap, never waiting or hidden ones', function () {
    $live = growthPage($this->tenant, $this->campaign, User::factory()->create());
    $closed = growthPage($this->tenant, $this->campaign, User::factory()->create(), FundraiserStatus::Closed);
    $pending = growthPage($this->tenant, $this->campaign, User::factory()->create(), FundraiserStatus::Pending);
    $hidden = growthPage($this->tenant, $this->campaign, User::factory()->create(), FundraiserStatus::Hidden);

    $this->get('http://sawt.amanah.test/sitemap.xml')->assertOk()
        ->assertSee('/fundraisers/'.$live->slug, false)
        ->assertSee('/fundraisers/'.$closed->slug, false)
        ->assertDontSee('/fundraisers/'.$pending->slug, false)
        ->assertDontSee('/fundraisers/'.$hidden->slug, false);
});
