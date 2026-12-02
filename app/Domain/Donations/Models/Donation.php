<?php

namespace App\Domain\Donations\Models;

use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Enums\DonationFrequency;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Database\Factories\DonationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One successful payment to a charity (FR-15/16). Only RecordDonation creates them, together with
 * the campaign's raised_amount, so the two always agree.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $campaign_id
 * @property int|null $recurring_donation_id
 * @property int $amount minor units of `currency`
 * @property string $currency
 * @property DonationFrequency $frequency
 * @property string|null $donor_name
 * @property string|null $donor_email
 * @property string $stripe_reference Checkout Session (one-time) or invoice (monthly) id
 * @property Carbon $paid_at
 * @property Carbon $created_at
 */
class Donation extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<DonationFactory> */
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'campaign_id',
        'recurring_donation_id',
        'amount',
        'currency',
        'frequency',
        'donor_name',
        'donor_email',
        'stripe_reference',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'frequency' => DonationFrequency::class,
            'paid_at' => 'datetime',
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
     * @return BelongsTo<RecurringDonation, $this>
     */
    public function recurringDonation(): BelongsTo
    {
        return $this->belongsTo(RecurringDonation::class);
    }
}
