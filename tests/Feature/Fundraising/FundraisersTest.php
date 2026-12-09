<?php

/*
| Peer-to-peer fundraising, part 1: a supporter (any verified account, not a charity member) starts their
| own page under a campaign; gifts on the page go to the charity like every gift and count toward both
| the page and the campaign. The campaign decides whether pages are allowed and whether they need approval;
| the plan must include peer_to_peer (Pro, Enterprise, the free trial).
*/

use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Models\Donation;
use App\Domain\Fundraising\Enums\FundraiserStatus;
use App\Domain\Fundraising\Models\Fundraiser;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    Storage::fake(Donation::RECEIPT_DISK);

    $this->tenant = Tenant::factory()->create(['subdomain' => 'sawt', 'name' => 'Sawt Charity', 'settings' => ['locale' => 'en']]);
    $this->tenant->forceFill(['stripe_account_id' => 'acct_sawt', 'stripe_details_submitted' => true, 'stripe_charges_enabled' => true])->save();
    $this->campaign = asTenant($this->tenant, fn () => Campaign::factory()->published()->withFundraising()->create([
        'title' => ['ar' => 'كسوة الشتاء', 'en' => 'Winter clothes'],
        'goal_amount' => 10_000_000,
        'currency' => 'SAR',
    ]));
    $this->campaignPage = 'http://sawt.amanah.test/donate/'.$this->campaign->id;
    $this->createPage = $this->campaignPage.'/fundraise';
    $this->supporter = User::factory()->create(['name' => 'Ahmed Ali', 'locale' => 'en']);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function fundraiserFor(Tenant $tenant, Campaign $campaign, User $user, ?FundraiserStatus $status = FundraiserStatus::Live, array $attributes = []): Fundraiser
{
    return asTenant($tenant, function () use ($campaign, $user, $status, $attributes): Fundraiser {
        $fundraiser = Fundraiser::factory()->make(['campaign_id' => $campaign->id, 'user_id' => $user->id, 'slug' => 'ahmed-ali-abc123', ...$attributes]);
        $fundraiser->status = $status;
        $fundraiser->save();

        return $fundraiser;
    });
}

function fundraiserPage(Fundraiser $fundraiser): string
{
    return 'http://sawt.amanah.test/fundraisers/'.$fundraiser->slug;
}

describe('offering fundraising on the campaign page', function () {
    it('invites supporters to start a page when the campaign and the plan allow it', function () {
        $this->get($this->campaignPage)->assertOk()
            ->assertSee('Fundraise for this campaign')
            ->assertSee($this->createPage);
    });

    it('does not offer it when the campaign has it off or the plan does not include it', function () {
        asTenant($this->tenant, fn () => $this->campaign->update(['fundraising_enabled' => false]));
        $this->get($this->campaignPage)->assertOk()->assertDontSee('Fundraise for this campaign');

        asTenant($this->tenant, fn () => $this->campaign->update(['fundraising_enabled' => true]));
        subscribeTenant($this->tenant, 'amanah_starter');
        $this->get($this->campaignPage)->assertOk()->assertDontSee('Fundraise for this campaign');
    });
});

describe('a supporter account', function () {
    it('sends guests to log in first', function () {
        $this->get($this->createPage)->assertRedirect('http://amanah.test/login');
    });

    it('is created on the central join page without a charity, and asks for the email to be verified', function () {
        Notification::fake();

        $snapshot = livewireSnapshot('http://amanah.test/join');
        livewireUpdate('http://amanah.test', $snapshot, 'join', [
            'name' => 'Sara Omar',
            'email' => 'Sara@Example.com',
            'password' => 'a-long-Passphrase-42',
            'password_confirmation' => 'a-long-Passphrase-42',
        ])->assertOk();

        $user = User::query()->where('email', 'sara@example.com')->sole();
        expect($user->name)->toBe('Sara Omar')
            ->and($user->hasVerifiedEmail())->toBeFalse()
            ->and($user->tenants()->count())->toBe(0);
        $this->assertAuthenticatedAs($user);
        Notification::assertSentTo($user, VerifyEmail::class);
    });

    it('refuses an email that already has an account', function () {
        $snapshot = livewireSnapshot('http://amanah.test/join');
        $response = livewireUpdate('http://amanah.test', $snapshot, 'join', [
            'name' => 'Someone', 'email' => $this->supporter->email,
            'password' => 'a-long-Passphrase-42', 'password_confirmation' => 'a-long-Passphrase-42',
        ]);

        expect(livewireResult($response)['data']['email'])->toBe($this->supporter->email)
            ->and(User::query()->where('email', $this->supporter->email)->count())->toBe(1);
        $this->assertGuest();
    });

    it('goes back to the fundraising form once the email is verified', function () {
        $user = User::factory()->unverified()->create();
        $verifyUrl = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);

        $this->actingAs($user)->withSession(['url.intended' => $this->createPage])
            ->get($verifyUrl)
            ->assertRedirect($this->createPage);
        expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    });
});

describe('starting a fundraising page', function () {
    it('creates a page that waits for the charity’s approval, seen only by its owner', function () {
        $this->actingAs($this->supporter);

        $response = submitHtmlForm($this->createPage, [
            'title' => 'My birthday fundraiser',
            'story' => 'Instead of gifts this year, help me dress 25 families.',
            'goal' => '٥٠٠٠',
        ]);

        $fundraiser = asTenant($this->tenant, fn () => Fundraiser::query()->sole());
        expect($fundraiser)
            ->status->toBe(FundraiserStatus::Pending)
            ->campaign_id->toBe($this->campaign->id)
            ->user_id->toBe($this->supporter->id)
            ->goal_amount->toBe(500_000)
            ->currency->toBe('SAR')
            ->and($fundraiser->slug)->toStartWith('ahmed-ali-');
        $response->assertRedirect(fundraiserPage($fundraiser));

        $this->get(fundraiserPage($fundraiser))->assertOk()
            ->assertSee('My birthday fundraiser')
            ->assertSee('Only you can see this page until Sawt Charity approves it.')
            ->assertDontSee('name="amount"', false);

        auth()->logout();
        $this->get(fundraiserPage($fundraiser))->assertNotFound();
    });

    it('goes live at once when the campaign does not ask for approval, with the gift form', function () {
        asTenant($this->tenant, fn () => $this->campaign->update(['fundraisers_need_approval' => false]));
        $this->actingAs($this->supporter);

        submitHtmlForm($this->createPage, ['title' => 'Ahmed’s winter challenge', 'story' => 'Every coat counts.', 'goal' => '5000']);

        $fundraiser = asTenant($this->tenant, fn () => Fundraiser::query()->sole());
        expect($fundraiser->status)->toBe(FundraiserStatus::Live);

        auth()->logout();
        $this->get(fundraiserPage($fundraiser))->assertOk()
            ->assertSee('Ahmed’s winter challenge')
            ->assertSee('A fundraising page by Ahmed Ali for Sawt Charity')
            ->assertSee('Give through Ahmed Ali’s page')
            ->assertSee('name="amount"', false);
    });

    it('opens the page the supporter already has instead of making a second one', function () {
        $existing = fundraiserFor($this->tenant, $this->campaign, $this->supporter);
        $this->actingAs($this->supporter);

        $this->get($this->createPage)->assertRedirect(fundraiserPage($existing));
        $this->post($this->createPage, ['title' => 'Again', 'story' => 'Again', 'goal' => '100'])->assertRedirect(fundraiserPage($existing));

        expect(asTenant($this->tenant, fn () => Fundraiser::query()->count()))->toBe(1);
    });

    it('checks what it can before saving anything', function (array $input, string $field) {
        $this->actingAs($this->supporter)->from($this->createPage)
            ->post($this->createPage, [...['title' => 'Title', 'story' => 'Story', 'goal' => '5000'], ...$input])
            ->assertRedirect($this->createPage)
            ->assertSessionHasErrors($field);

        expect(asTenant($this->tenant, fn () => Fundraiser::query()->count()))->toBe(0);
    })->with([
        'no title' => [['title' => ''], 'title'],
        'no story' => [['story' => ''], 'story'],
        'goal below the minimum' => [['goal' => '10'], 'goal'],
        'goal with decimals' => [['goal' => '100.5'], 'goal'],
        'goal above the maximum' => [['goal' => '1000001'], 'goal'],
    ]);

    it('is refused when fundraising is not possible', function (Closure $change, string $message) {
        $change($this);
        $this->actingAs($this->supporter);

        $this->get($this->createPage)->assertOk()->assertSee($message)->assertDontSee('name="story"', false);
        $this->post($this->createPage, ['title' => 'Title', 'story' => 'Story', 'goal' => '5000'])
            ->assertSessionHasErrors(['fundraiser' => $message]);

        expect(asTenant($this->tenant, fn () => Fundraiser::query()->count()))->toBe(0);
    })->with([
        'the campaign has it off' => [
            fn ($test) => asTenant($test->tenant, fn () => $test->campaign->update(['fundraising_enabled' => false])),
            'This campaign is not taking new fundraising pages.',
        ],
        'the campaign has ended' => [
            fn ($test) => asTenant($test->tenant, fn () => $test->campaign->forceFill(['ends_at' => now()->subDay()])->save()),
            'This campaign is not taking new fundraising pages.',
        ],
        'the plan does not include it' => [
            fn ($test) => subscribeTenant($test->tenant, 'amanah_starter'),
            'This charity is not taking new fundraising pages right now.',
        ],
        'the charity is read-only' => [
            fn ($test) => $test->tenant->forceFill(['status' => TenantStatus::ReadOnly])->save(),
            'This charity is not taking new fundraising pages right now.',
        ],
        'the charity cannot take donations' => [
            fn ($test) => $test->tenant->forceFill(['stripe_charges_enabled' => false])->save(),
            'This charity is not taking new fundraising pages right now.',
        ],
    ]);

    it('keeps pages of other charities and hidden pages out of sight', function () {
        $hidden = fundraiserFor($this->tenant, $this->campaign, $this->supporter, FundraiserStatus::Hidden);
        $other = Tenant::factory()->create(['subdomain' => 'fajr']);
        $otherCampaign = asTenant($other, fn () => Campaign::factory()->published()->create());
        $foreign = asTenant($other, fn () => Fundraiser::factory()->live()->create(['campaign_id' => $otherCampaign->id, 'slug' => 'foreign-page-1']));

        $this->get(fundraiserPage($hidden))->assertNotFound();
        $this->get('http://sawt.amanah.test/fundraisers/'.$foreign->slug)->assertNotFound();

        $this->actingAs($this->supporter)->get(fundraiserPage($hidden))->assertOk()
            ->assertSee('Sawt Charity has hidden this page. Only you can see it.');
    });
});

describe('giving on a fundraising page', function () {
    it('sends the page with the gift to Stripe Checkout, and brings a cancelling donor back to it', function () {
        $fundraiser = fundraiserFor($this->tenant, $this->campaign, $this->supporter);
        $stripe = fakeStripe(['post /v1/checkout/sessions' => ['id' => 'cs_test_1', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1']]);

        submitHtmlForm(fundraiserPage($fundraiser), ['amount' => '250'])
            ->assertStatus(303)
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_1');

        $sent = $stripe->sent('post /v1/checkout/sessions');
        expect($stripe->accountOf('post /v1/checkout/sessions'))->toBe('acct_sawt')
            ->and($sent['metadata'])->toMatchArray(['campaign_id' => (string) $this->campaign->id, 'fundraiser_id' => (string) $fundraiser->id])
            ->and($sent['payment_intent_data']['metadata']['fundraiser_id'])->toBe((string) $fundraiser->id)
            ->and($sent['cancel_url'])->toBe(fundraiserPage($fundraiser))
            ->and($sent['success_url'])->toBe($this->campaignPage.'/thanks?session_id={CHECKOUT_SESSION_ID}');
    });

    it('takes no gifts on a page that is not live', function (FundraiserStatus $status) {
        $fundraiser = fundraiserFor($this->tenant, $this->campaign, $this->supporter, $status);
        $stripe = fakeStripe();

        $this->post(fundraiserPage($fundraiser), ['amount' => '100', 'frequency' => 'once'])
            ->assertRedirect(fundraiserPage($fundraiser))
            ->assertSessionHasErrors(['donation' => 'This fundraising page is not taking donations right now.']);
        expect($stripe->requests)->toBe([]);
    })->with([FundraiserStatus::Pending, FundraiserStatus::Hidden, FundraiserStatus::Closed]);

    it('counts a paid gift toward the page and the campaign, once', function () {
        $fundraiser = fundraiserFor($this->tenant, $this->campaign, $this->supporter);
        $session = checkoutSession($this->tenant, $this->campaign, [
            'metadata' => ['tenant_id' => (string) $this->tenant->id, 'campaign_id' => (string) $this->campaign->id, 'frequency' => 'once', 'fundraiser_id' => (string) $fundraiser->id],
        ]);
        fakeStripe(['get /v1/checkout/sessions/cs_test_1' => $session]);

        donationWebhook('checkout.session.completed', ['id' => 'cs_test_1', 'object' => 'checkout.session'], 'evt_1')->assertOk();
        donationWebhook('checkout.session.completed', ['id' => 'cs_test_1', 'object' => 'checkout.session'], 'evt_2')->assertOk();

        [$donation, $fresh, $campaign] = asTenant($this->tenant, fn () => [Donation::query()->sole(), $fundraiser->fresh(), $this->campaign->fresh()]);
        expect($donation->fundraiser_id)->toBe($fundraiser->id)
            ->and($fresh->raised_amount)->toBe(10_000)
            ->and($fresh->donations_count)->toBe(1)
            ->and($campaign->raised_amount)->toBe(10_000);

        $this->get(fundraiserPage($fundraiser))->assertOk()
            ->assertSee('Huda Ali')
            ->assertSee('1 gift');
    });

    it('counts every month of a monthly gift made on the page', function () {
        $fundraiser = fundraiserFor($this->tenant, $this->campaign, $this->supporter);
        fakeStripe([
            'get /v1/invoices/in_1' => ['id' => 'in_1', 'object' => 'invoice', 'status' => 'paid', 'amount_paid' => 5_000, 'currency' => 'sar',
                'customer' => 'cus_1', 'customer_name' => 'Huda Ali', 'customer_email' => 'huda@example.com',
                'parent' => ['subscription_details' => ['subscription' => 'sub_1']]],
            'get /v1/subscriptions/sub_1' => ['id' => 'sub_1', 'object' => 'subscription', 'status' => 'active',
                'metadata' => ['tenant_id' => (string) $this->tenant->id, 'campaign_id' => (string) $this->campaign->id, 'fundraiser_id' => (string) $fundraiser->id]],
        ]);

        donationWebhook('invoice.paid', ['id' => 'in_1', 'object' => 'invoice'], 'evt_in_1')->assertOk();

        expect(asTenant($this->tenant, fn () => [Donation::query()->sole()->fundraiser_id, $fundraiser->fresh()->raised_amount]))
            ->toBe([$fundraiser->id, 5_000]);
    });

    it('does not credit a page of another campaign named in the metadata', function () {
        $otherCampaign = asTenant($this->tenant, fn () => Campaign::factory()->published()->create());
        $elsewhere = fundraiserFor($this->tenant, $otherCampaign, $this->supporter);
        fakeStripe(['get /v1/checkout/sessions/cs_test_1' => checkoutSession($this->tenant, $this->campaign, [
            'metadata' => ['tenant_id' => (string) $this->tenant->id, 'campaign_id' => (string) $this->campaign->id, 'frequency' => 'once', 'fundraiser_id' => (string) $elsewhere->id],
        ])]);

        donationWebhook('checkout.session.completed', ['id' => 'cs_test_1', 'object' => 'checkout.session'])->assertOk();

        expect(asTenant($this->tenant, fn () => [Donation::query()->sole()->fundraiser_id, $elsewhere->fresh()->raised_amount, $this->campaign->fresh()->raised_amount]))
            ->toBe([null, 0, 10_000]);
    });
});
