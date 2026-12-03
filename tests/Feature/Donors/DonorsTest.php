<?php

/*
| FR-20 donors (one per email per charity, kept up to date when gifts are recorded) and the
| Donors page; FR-21 CSV export of donations in the background, with a signed download link.
*/

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Actions\RecordDonation;
use App\Domain\Donations\DonorDetails;
use App\Domain\Donations\Enums\DonationFrequency;
use App\Domain\Donations\Models\Donation;
use App\Domain\Donors\Jobs\ExportDonations;
use App\Domain\Donors\Models\Donor;
use App\Domain\Donors\Notifications\DonationsExportReady;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Livewire\Tenant\Donors;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    Storage::fake(Donation::RECEIPT_DISK);
    Notification::fake();

    $this->tenant = Tenant::factory()->create(['subdomain' => 'sawt', 'settings' => ['locale' => 'en', 'currency' => 'SAR']]);
    $this->owner = addMember($this->tenant, TenantRole::Owner);
    $this->campaign = asTenant($this->tenant, fn () => Campaign::factory()->published()->create([
        'title' => ['ar' => 'إفطار صائم', 'en' => 'Ramadan meals'],
        'currency' => 'SAR',
    ]));
});

/**
 * Record a paid gift the way Stripe's webhook does.
 */
function giveTo(Tenant $tenant, Campaign $campaign, string $reference, int $amount, ?string $email, ?string $name = 'Huda Ali', ?Carbon $paidAt = null, bool $anonymous = false, string $currency = 'SAR'): ?Donation
{
    return asTenant($tenant, fn () => app(RecordDonation::class)->handle($campaign, $amount, $currency, DonationFrequency::Once, $reference,
        new DonorDetails($name, $email, $anonymous), paidAt: $paidAt));
}

describe('keeping donors up to date', function () {
    it('makes one donor per email, whatever its case, and counts each gift once', function () {
        giveTo($this->tenant, $this->campaign, 'cs_1', 10_000, 'Huda@Example.com', 'Huda', Carbon::parse('2026-03-01'));
        giveTo($this->tenant, $this->campaign, 'cs_2', 5_000, 'huda@example.com', 'Huda Ali', Carbon::parse('2026-01-15'));
        giveTo($this->tenant, $this->campaign, 'cs_2', 5_000, 'huda@example.com');

        $donor = asTenant($this->tenant, fn () => Donor::query()->sole());
        expect($donor)
            ->email->toBe('huda@example.com')
            ->name->toBe('Huda Ali')
            ->donations_count->toBe(2)
            ->and($donor->first_donated_at->toDateString())->toBe('2026-01-15')
            ->and($donor->last_donated_at->toDateString())->toBe('2026-03-01')
            ->and(asTenant($this->tenant, fn () => Donation::query()->pluck('donor_id')->unique()->all()))->toBe([$donor->id]);
    });

    it('keeps the same email at two charities as two donors', function () {
        $fajr = Tenant::factory()->create(['subdomain' => 'fajr']);
        $fajrCampaign = asTenant($fajr, fn () => Campaign::factory()->published()->create());

        giveTo($this->tenant, $this->campaign, 'cs_1', 10_000, 'huda@example.com');
        giveTo($fajr, $fajrCampaign, 'cs_2', 10_000, 'huda@example.com');

        expect(asTenant($this->tenant, fn () => Donor::query()->sole()->donations_count))->toBe(1)
            ->and(asTenant($fajr, fn () => Donor::query()->sole()->donations_count))->toBe(1);
    });

    it('records a gift without an email, with no donor', function () {
        $donation = giveTo($this->tenant, $this->campaign, 'cs_1', 10_000, null);

        expect($donation->donor_id)->toBeNull()
            ->and(asTenant($this->tenant, fn () => Donor::query()->count()))->toBe(0);
    });
});

describe('the donors page', function () {
    it('is open to every member', function (TenantRole $role) {
        giveTo($this->tenant, $this->campaign, 'cs_1', 10_000, 'huda@example.com');

        $this->actingAs(addMember($this->tenant, $role))
            ->get('http://sawt.amanah.test/donors')
            ->assertOk()
            ->assertSeeLivewire(Donors::class)
            ->assertSee('Huda Ali')
            ->assertSee('huda@example.com');
    })->with([TenantRole::Owner, TenantRole::Admin, TenantRole::Accountant]);

    it('is closed to guests and to people of other charities', function () {
        $this->get('http://sawt.amanah.test/donors')->assertRedirect();

        $outsider = User::factory()->create();
        $this->actingAs($outsider)->get('http://sawt.amanah.test/donors')->assertForbidden();
    });

    it('shows each donor’s total per currency and only this charity’s donors', function () {
        $fajr = Tenant::factory()->create(['subdomain' => 'fajr']);
        giveTo($fajr, asTenant($fajr, fn () => Campaign::factory()->published()->create()), 'cs_f', 10_000, 'other@example.com', 'Other Charity Donor');
        giveTo($this->tenant, $this->campaign, 'cs_1', 10_000, 'huda@example.com', anonymous: true);
        giveTo($this->tenant, $this->campaign, 'cs_2', 15_050, 'huda@example.com');
        giveTo($this->tenant, $this->campaign, 'cs_3', 2_000, 'huda@example.com', currency: 'USD');

        $this->actingAs($this->owner)->get('http://sawt.amanah.test/donors')->assertOk()
            ->assertSee(e(Money::format(25_050, 'SAR')), false)
            ->assertSee(e(Money::format(2_000, 'USD')), false)
            ->assertSee('Anonymous in public')
            ->assertDontSee('Other Charity Donor');
    });

    it('finds donors by name or email', function () {
        giveTo($this->tenant, $this->campaign, 'cs_1', 10_000, 'huda@example.com', 'Huda Ali');
        giveTo($this->tenant, $this->campaign, 'cs_2', 10_000, 'omar@example.org', 'Omar Saleh');

        $this->actingAs($this->owner);
        livewireAsTenant($this->tenant, Donors::class)
            ->set('search', 'omar')->assertSee('Omar Saleh')->assertDontSee('Huda Ali')
            ->set('search', 'EXAMPLE.COM')->assertSee('Huda Ali')->assertDontSee('Omar Saleh')
            ->set('search', '%')->assertSee('No donors match your search');
    });

    it('moves through the pages through the real Livewire endpoint, latest gift first', function () {
        foreach (range(1, Donors::PER_PAGE + 1) as $i) {
            giveTo($this->tenant, $this->campaign, "cs_$i", 1_000, "donor$i@example.com", "Donor $i", now()->subDays($i));
        }

        $this->actingAs($this->owner);
        $html = (string) $this->get('http://sawt.amanah.test/donors')->assertSee('Donor 1<', false)->assertDontSee('Donor 26<', false)->getContent();
        preg_match("/showPage\\('([^']+)'\\)/", $html, $next);

        $response = livewireUpdate('http://sawt.amanah.test', livewireSnapshot('http://sawt.amanah.test/donors'), 'showPage', params: [$next[1]])->assertOk();

        expect((string) $response->json('components.0.effects.html'))->toContain('Donor 26<')->not->toContain('Donor 1<');
    });
});

describe('exporting donations', function () {
    it('builds the CSV in the background and emails the member a link', function () {
        giveTo($this->tenant, $this->campaign, 'cs_old', 9_900, 'old@example.com', 'Too Early', Carbon::parse('2025-12-31 23:00'));
        giveTo($this->tenant, $this->campaign, 'cs_1', 25_000, 'huda@example.com', 'هدى علي', Carbon::parse('2026-02-10 12:00'), anonymous: true);
        giveTo($this->tenant, $this->campaign, 'cs_2', 1_000, 'evil@example.com', '=HYPERLINK("http://evil.test")', Carbon::parse('2026-03-31 18:00'));

        $this->actingAs($this->owner);
        livewireAsTenant($this->tenant, Donors::class)
            ->set('from', '2026-01-01')->set('to', '2026-03-31')
            ->call('export')
            ->assertHasNoErrors()
            ->assertSee('We are preparing your file.');

        $ready = null;
        Notification::assertSentTo($this->owner, DonationsExportReady::class, function (DonationsExportReady $mail) use (&$ready) {
            $ready = $mail;
            $message = $mail->toMail($this->owner);

            return $message->subject === 'Your donations export for '.$this->tenant->name.' is ready'
                && str_contains($message->introLines[0], '1 January 2026 to 31 March 2026')
                && str_starts_with((string) $message->actionUrl, 'http://sawt.amanah.test/exports/');
        });

        $csv = Storage::disk(ExportDonations::DISK)->get('exports/'.$this->tenant->id.'/'.$ready->file);
        $rows = array_map(str_getcsv(...), explode("\n", trim(substr($csv, 3))));

        expect(substr($csv, 0, 3))->toBe("\xEF\xBB\xBF")
            ->and($rows)->toHaveCount(3)
            ->and($rows[0][0])->toBe('Date')
            // The 2025 gift was recorded first, so it holds receipt 0001.
            ->and($rows[1])->toBe(['2026-02-10 12:00', 'SAWT-0002', 'هدى علي', 'huda@example.com', 'Yes', 'Ramadan meals', 'Once', '250.00', 'SAR', 'cs_1'])
            ->and($rows[2][2])->toBe('\'=HYPERLINK("http://evil.test")');
    });

    it('downloads the file from the signed link, for members of this charity only', function () {
        giveTo($this->tenant, $this->campaign, 'cs_1', 25_000, 'huda@example.com');
        $this->actingAs($this->owner);
        livewireAsTenant($this->tenant, Donors::class)->call('export');
        Notification::assertSentTo($this->owner, DonationsExportReady::class, function (DonationsExportReady $mail) {
            $this->url = $mail->downloadUrl();

            return true;
        });

        $this->get($this->url)->assertOk()->assertDownload('donations-'.now()->startOfYear()->toDateString().'-to-'.now()->toDateString().'.csv');

        $this->get(preg_replace('/signature=\w+/', 'signature=forged', $this->url))->assertForbidden();
        $this->actingAs(User::factory()->create())->get($this->url)->assertForbidden();
        $this->travel(ExportDonations::EXPORT_DAYS + 1)->days();
        $this->actingAs($this->owner)->get($this->url)->assertForbidden();
    });

    it('never serves a file of another charity, even with a signed link', function () {
        Storage::disk(ExportDonations::DISK)->put('exports/999/donations-2026-01-01-to-2026-01-31-aaaaaaaaaaaaaaaaaaaa.csv', 'secret');

        $this->actingAs($this->owner)
            ->get(URL::temporarySignedRoute('tenant.exports.show', now()->addDay(), ['subdomain' => 'sawt', 'file' => 'donations-2026-01-01-to-2026-01-31-aaaaaaaaaaaaaaaaaaaa.csv']))
            ->assertNotFound();
    });

    it('checks the dates and limits how often a member can export', function () {
        $this->actingAs($this->owner);
        $page = livewireAsTenant($this->tenant, Donors::class);

        $page->set('from', '2026-03-01')->set('to', '2026-02-01')->call('export')->assertHasErrors(['to' => 'after_or_equal']);

        $page->set('to', '2026-03-31');
        foreach (range(1, Donors::EXPORTS_PER_MINUTE) as $attempt) {
            $page->call('export')->assertHasNoErrors();
        }
        $page->call('export')->assertHasErrors(['from' => 'Too many exports. Please wait a minute and try again.']);
    });

    it('still works while the charity is read-only: the data is the charity’s', function () {
        $this->tenant->update(['status' => TenantStatus::ReadOnly]);
        $this->actingAs($this->owner);

        $response = livewireUpdate('http://sawt.amanah.test', livewireSnapshot('http://sawt.amanah.test/donors'), 'export')->assertOk();

        expect((string) $response->json('components.0.effects.html'))->toContain('We are preparing your file.');
        Notification::assertSentTo($this->owner, DonationsExportReady::class);
    });

    it('removes export files once their links have expired', function () {
        $disk = Storage::disk(ExportDonations::DISK);
        $disk->put('exports/1/old.csv', 'x');
        touch($disk->path('exports/1/old.csv'), now()->subDays(ExportDonations::EXPORT_DAYS + 1)->getTimestamp());
        $disk->put('exports/1/new.csv', 'x');

        $this->artisan('exports:prune')->assertSuccessful();

        expect($disk->exists('exports/1/old.csv'))->toBeFalse()
            ->and($disk->exists('exports/1/new.csv'))->toBeTrue();
    });
});
