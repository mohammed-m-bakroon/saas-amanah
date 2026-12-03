<?php

/*
| FR-17 receipts (numbered per charity, PDF, emailed once in the donor's language), the FR-16
| "stop my monthly gift" link, FR-18 anonymous gifts and NFR-04 rate limits.
*/

use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Models\Donation;
use App\Domain\Donations\Models\RecurringDonation;
use App\Domain\Donations\Notifications\DonationReceipt;
use App\Domain\Donations\Receipts\ReceiptGenerator;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    Storage::fake(Donation::RECEIPT_DISK);
    Notification::fake();

    $this->tenant = Tenant::factory()->create(['subdomain' => 'sawt', 'settings' => ['locale' => 'en']]);
    $this->tenant->forceFill(['stripe_account_id' => 'acct_sawt', 'stripe_details_submitted' => true, 'stripe_charges_enabled' => true])->save();
    $this->campaign = asTenant($this->tenant, fn () => Campaign::factory()->published()->create([
        'title' => ['ar' => 'إفطار صائم', 'en' => 'Ramadan meals'],
        'currency' => 'SAR',
    ]));
});

/**
 * A monthly gift whose first month Stripe has just paid, recorded through the Connect webhook.
 */
function recordMonthlyGift(Tenant $tenant, Campaign $campaign): RecurringDonation
{
    fakeStripe([
        'get /v1/subscriptions/sub_1' => ['id' => 'sub_1', 'object' => 'subscription', 'status' => 'active',
            'metadata' => ['tenant_id' => (string) $tenant->id, 'campaign_id' => (string) $campaign->id, 'frequency' => 'monthly', 'locale' => 'en']],
        'get /v1/invoices/in_1' => ['id' => 'in_1', 'object' => 'invoice', 'amount_paid' => 5_000, 'currency' => 'sar', 'customer' => 'cus_1',
            'customer_name' => 'Huda Ali', 'customer_email' => 'huda@example.com', 'parent' => ['subscription_details' => ['subscription' => 'sub_1']]],
    ]);
    donationWebhook('invoice.paid', ['id' => 'in_1', 'object' => 'invoice'])->assertOk();

    return asTenant($tenant, fn () => RecurringDonation::query()->sole());
}

describe('receipts', function () {
    it('numbers, stores and emails the receipt of a new gift exactly once, even when Stripe repeats the event', function () {
        fakeStripe(['get /v1/checkout/sessions/cs_test_1' => checkoutSession($this->tenant, $this->campaign)]);

        donationWebhook('checkout.session.completed', ['id' => 'cs_test_1', 'object' => 'checkout.session'])->assertOk();
        donationWebhook('checkout.session.completed', ['id' => 'cs_test_1', 'object' => 'checkout.session'], 'evt_2')->assertOk();

        $donation = asTenant($this->tenant, fn () => Donation::query()->sole());
        expect($donation)
            ->receipt_number->toBe(1)
            ->receipt_path->toBe('receipts/'.$this->tenant->id.'/SAWT-0001.pdf')
            ->receipt_sent_at->not->toBeNull()
            ->and($donation->receiptCode())->toBe('SAWT-0001')
            ->and(Storage::disk(Donation::RECEIPT_DISK)->get($donation->receipt_path))->toStartWith('%PDF');

        Notification::assertSentOnDemandTimes(DonationReceipt::class, 1);
        Notification::assertSentOnDemand(DonationReceipt::class, function (DonationReceipt $receipt, array $channels, AnonymousNotifiable $notifiable) {
            $mail = asTenant($this->tenant, fn () => $receipt->toMail($notifiable));

            return $notifiable->routes['mail'] === 'huda@example.com'
                && $mail->subject === 'Your donation receipt from '.$this->tenant->name
                && $mail->rawAttachments[0]['name'] === 'SAWT-0001.pdf'
                && $mail->actionUrl === $receipt->donation->receiptUrl()
                && ! str_contains(implode(' ', $mail->outroLines), 'stop my monthly gift');
        });
    });

    it('numbers each charity’s receipts on their own, one after the other', function () {
        $fajr = Tenant::factory()->create(['subdomain' => 'fajr']);
        $receipts = app(ReceiptGenerator::class);

        $sawt = asTenant($this->tenant, fn () => Donation::factory()->count(2)->create(['campaign_id' => $this->campaign->id])
            ->each(fn (Donation $d) => $receipts->ensure($d))->map->receiptCode()->all());
        $other = asTenant($fajr, fn () => tap(Donation::factory()->create(), fn (Donation $d) => $receipts->ensure($d))->receiptCode());

        // Running again keeps the number and the file.
        asTenant($this->tenant, fn () => $receipts->ensure(Donation::query()->orderBy('id')->firstOrFail()));

        expect($sawt)->toBe(['SAWT-0001', 'SAWT-0002'])
            ->and($other)->toBe('FAJR-0001')
            ->and($this->tenant->fresh()->last_receipt_number)->toBe(2);
    });

    it('puts a small copy of a large logo into the PDF, so the email stays light', function () {
        Storage::fake(Tenant::LOGO_DISK);
        $logo = UploadedFile::fake()->image('logo.png', 1600, 900)->store('tenants/'.$this->tenant->id, Tenant::LOGO_DISK);
        $this->tenant->mergeSettings(['logo_path' => $logo]);
        $donation = asTenant($this->tenant, fn () => Donation::factory()->create(['campaign_id' => $this->campaign->id]));

        asTenant($this->tenant, fn () => app(ReceiptGenerator::class)->ensure($donation));

        $copy = storage_path('framework/cache/mpdf/logo-'.md5_file(Storage::disk(Tenant::LOGO_DISK)->path($logo)).'.png');
        expect(getimagesize($copy)[0] ?? null)->toBe(400);
    });

    it('writes the email in the donor’s language', function () {
        fakeStripe(['get /v1/checkout/sessions/cs_test_1' => checkoutSession($this->tenant, $this->campaign, [
            'metadata' => ['tenant_id' => (string) $this->tenant->id, 'campaign_id' => (string) $this->campaign->id, 'locale' => 'ar'],
        ])]);

        donationWebhook('checkout.session.completed', ['id' => 'cs_test_1', 'object' => 'checkout.session'])->assertOk();

        Notification::assertSentOnDemand(DonationReceipt::class, fn (DonationReceipt $receipt) => $receipt->locale === 'ar');
        expect(asTenant($this->tenant, fn () => Donation::query()->sole()->locale))->toBe('ar');
    });

    it('adds the stop link to a monthly gift’s receipt', function () {
        $recurring = recordMonthlyGift($this->tenant, $this->campaign);

        Notification::assertSentOnDemand(DonationReceipt::class, function (DonationReceipt $receipt, array $channels, AnonymousNotifiable $notifiable) use ($recurring) {
            return str_contains(implode(' ', asTenant($this->tenant, fn () => $receipt->toMail($notifiable))->outroLines), $recurring->stopUrl());
        });
    });

    it('still makes the PDF when Stripe gave no email, but sends nothing', function () {
        fakeStripe(['get /v1/checkout/sessions/cs_test_1' => checkoutSession($this->tenant, $this->campaign, ['customer_details' => ['name' => null, 'email' => null]])]);

        donationWebhook('checkout.session.completed', ['id' => 'cs_test_1', 'object' => 'checkout.session'])->assertOk();

        expect(asTenant($this->tenant, fn () => Donation::query()->sole()))->receipt_number->toBe(1)->receipt_sent_at->toBeNull();
        Notification::assertNothingSent();
    });
});

describe('downloading a receipt', function () {
    it('serves the PDF from the signed link in the email', function () {
        $donation = asTenant($this->tenant, fn () => Donation::factory()->create(['campaign_id' => $this->campaign->id]));

        $this->get($donation->receiptUrl())
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload('SAWT-0001.pdf');
    });

    it('refuses links without a valid signature', function () {
        $donation = asTenant($this->tenant, fn () => Donation::factory()->create(['campaign_id' => $this->campaign->id]));

        $this->get('http://sawt.amanah.test/receipts/'.$donation->id)->assertForbidden();
        $this->get($donation->receiptUrl().'x')->assertForbidden();
    });

    it('does not find another charity’s donation, even with a signed link', function () {
        $fajr = Tenant::factory()->create(['subdomain' => 'fajr']);
        $foreign = asTenant($fajr, fn () => Donation::factory()->create());

        $this->get(URL::signedRoute('tenant.receipts.show', ['subdomain' => 'sawt', 'donation' => $foreign->id]))->assertNotFound();
    });
});

describe('stopping a monthly gift', function () {
    it('asks first, then cancels the subscription on the charity’s account', function () {
        $recurring = recordMonthlyGift($this->tenant, $this->campaign);
        $stripe = fakeStripe(['delete /v1/subscriptions/sub_1' => ['id' => 'sub_1', 'object' => 'subscription', 'status' => 'canceled']]);

        $this->get($recurring->stopUrl())->assertOk()
            ->assertSee('Ramadan meals')
            ->assertSee('Stop my monthly gift');
        expect($stripe->requests)->toBe([]);

        submitHtmlForm($recurring->stopUrl(), [])->assertRedirect($recurring->stopUrl());
        $this->get($recurring->stopUrl())->assertSee('Your monthly gift is stopped.');

        expect($stripe->accountOf('delete /v1/subscriptions/sub_1'))->toBe('acct_sawt')
            ->and(asTenant($this->tenant, fn () => $recurring->fresh()))->status->toBe(RecurringDonation::CANCELLED);

        // Opening the link again later.
        $this->get($recurring->stopUrl())->assertSee('This monthly gift was already stopped.');
    });

    it('marks it stopped when Stripe no longer has the subscription', function () {
        $recurring = asTenant($this->tenant, fn () => RecurringDonation::factory()->create(['campaign_id' => $this->campaign->id, 'stripe_subscription_id' => 'sub_1']));
        fakeStripe(['delete /v1/subscriptions/sub_1' => ['status' => 404, 'body' => ['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'message' => 'No such subscription']]]]);

        $this->post($recurring->stopUrl())->assertSessionHas('status', 'stopped');

        expect(asTenant($this->tenant, fn () => $recurring->fresh()->status))->toBe(RecurringDonation::CANCELLED);
    });

    it('keeps the gift and says so when Stripe is down', function () {
        $recurring = asTenant($this->tenant, fn () => RecurringDonation::factory()->create(['campaign_id' => $this->campaign->id, 'stripe_subscription_id' => 'sub_1']));
        fakeStripe(['delete /v1/subscriptions/sub_1' => ['status' => 500, 'body' => ['error' => ['type' => 'api_error', 'message' => 'Down']]]]);

        $this->post($recurring->stopUrl())
            ->assertSessionHasErrors(['stop' => 'We could not stop your monthly gift right now. Please try again in a few minutes.']);

        expect(asTenant($this->tenant, fn () => $recurring->fresh()->status))->toBe(RecurringDonation::ACTIVE);
    });

    it('refuses unsigned links, so nobody can stop someone else’s gift', function () {
        $recurring = asTenant($this->tenant, fn () => RecurringDonation::factory()->create(['campaign_id' => $this->campaign->id]));
        $stripe = fakeStripe();

        $this->post('http://sawt.amanah.test/monthly-gifts/'.$recurring->id.'/stop')->assertForbidden();

        expect($stripe->requests)->toBe([])
            ->and(asTenant($this->tenant, fn () => $recurring->fresh()->status))->toBe(RecurringDonation::ACTIVE);
    });
});

describe('anonymous gifts', function () {
    it('sends the donor’s choice to Checkout from the real form', function () {
        $stripe = fakeStripe(['post /v1/checkout/sessions' => ['id' => 'cs_test_1', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1']]);

        submitHtmlForm('http://sawt.amanah.test/donate/'.$this->campaign->id, ['amount' => '100', 'anonymous' => '1'])->assertStatus(303);

        expect($stripe->sent('post /v1/checkout/sessions')['metadata']['anonymous'])->toBe('1');
    });

    it('hides the name on public pages but keeps it for the charity and the receipt', function () {
        fakeStripe(['get /v1/checkout/sessions/cs_test_1' => checkoutSession($this->tenant, $this->campaign, [
            'metadata' => ['tenant_id' => (string) $this->tenant->id, 'campaign_id' => (string) $this->campaign->id, 'anonymous' => '1'],
        ])]);

        donationWebhook('checkout.session.completed', ['id' => 'cs_test_1', 'object' => 'checkout.session'])->assertOk();

        expect(asTenant($this->tenant, fn () => Donation::query()->sole()))
            ->is_anonymous->toBeTrue()
            ->donor_name->toBe('Huda Ali')
            ->publicName()->toBe('Anonymous donor');
        Notification::assertSentOnDemandTimes(DonationReceipt::class, 1);
    });
});

describe('rate limits', function () {
    it('slows down visitors who hammer the thanks page and the email links', function () {
        $recurring = asTenant($this->tenant, fn () => RecurringDonation::factory()->create(['campaign_id' => $this->campaign->id]));
        $thanks = 'http://sawt.amanah.test/donate/'.$this->campaign->id.'/thanks';

        foreach (range(1, 20) as $attempt) {
            $this->get($thanks)->assertOk();
        }
        $this->get($thanks)->assertTooManyRequests();

        foreach (range(1, 10) as $attempt) {
            $this->get($recurring->stopUrl())->assertOk();
        }
        $this->get($recurring->stopUrl())->assertTooManyRequests();
    });
});
