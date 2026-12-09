<?php

namespace App\Domain\Donations\Models;

use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Enums\DonationFrequency;
use App\Domain\Donors\Models\Donor;
use App\Domain\Fundraising\Models\Fundraiser;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Support\Locale;
use Database\Factories\DonationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * One successful payment to a charity (FR-15/16). Only RecordDonation creates them, together with
 * the campaign's raised_amount, so the two always agree.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $campaign_id
 * @property int|null $donor_id null when Stripe gave no email (FR-20)
 * @property int|null $recurring_donation_id
 * @property int|null $fundraiser_id given on a supporter's fundraising page
 * @property int $amount minor units of `currency`
 * @property string $currency
 * @property DonationFrequency $frequency
 * @property string|null $donor_name
 * @property string|null $donor_email
 * @property bool $is_anonymous name hidden on public pages (FR-18)
 * @property string|null $locale language of the receipt
 * @property string $stripe_reference Checkout Session (one-time) or invoice (monthly) id
 * @property int|null $receipt_number sequential per charity (FR-17)
 * @property string|null $receipt_path the PDF on the private RECEIPT_DISK
 * @property Carbon|null $receipt_sent_at
 * @property Carbon $paid_at
 * @property Carbon $created_at
 */
class Donation extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<DonationFactory> */
    use HasFactory;

    /** Receipt PDFs are private: they carry the donor's name and email. */
    public const RECEIPT_DISK = 'local';

    protected $fillable = [
        'tenant_id',
        'campaign_id',
        'donor_id',
        'recurring_donation_id',
        'fundraiser_id',
        'amount',
        'currency',
        'frequency',
        'donor_name',
        'donor_email',
        'is_anonymous',
        'locale',
        'stripe_reference',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'frequency' => DonationFrequency::class,
            'is_anonymous' => 'boolean',
            'receipt_number' => 'integer',
            'paid_at' => 'datetime',
            'receipt_sent_at' => 'datetime',
        ];
    }

    protected static function newFactory(): DonationFactory
    {
        return DonationFactory::new();
    }

    /**
     * @return BelongsTo<Campaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /**
     * @return BelongsTo<Donor, $this>
     */
    public function donor(): BelongsTo
    {
        return $this->belongsTo(Donor::class);
    }

    /**
     * @return BelongsTo<RecurringDonation, $this>
     */
    public function recurringDonation(): BelongsTo
    {
        return $this->belongsTo(RecurringDonation::class);
    }

    /**
     * @return BelongsTo<Fundraiser, $this>
     */
    public function fundraiser(): BelongsTo
    {
        return $this->belongsTo(Fundraiser::class);
    }

    /**
     * The name shown on public pages: never the name of an anonymous donor (FR-18).
     */
    public function publicName(): string
    {
        return $this->is_anonymous || $this->donor_name === null ? __('Anonymous donor') : $this->donor_name;
    }

    /**
     * "SAWT-0042": the charity's prefix and the receipt's sequential number.
     */
    public function receiptCode(): ?string
    {
        if ($this->receipt_number === null) {
            return null;
        }

        $subdomain = $this->relationLoaded('tenant')
            ? (string) $this->getRelation('tenant')?->subdomain
            : (string) $this->tenant()->value('subdomain');

        return strtoupper($subdomain).'-'.str_pad((string) $this->receipt_number, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Download link for the donor's email. Signed with no expiry: people keep receipts for years.
     */
    public function receiptUrl(): string
    {
        return URL::signedRoute('tenant.receipts.show', [
            'subdomain' => $this->tenant()->value('subdomain'),
            'donation' => $this->id,
        ]);
    }

    /**
     * The language of the donor's receipt and email.
     */
    public function receiptLocale(): string
    {
        return Locale::isSupported($this->locale) ? (string) $this->locale : (string) config('app.locale');
    }
}
