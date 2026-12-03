<?php

namespace App\Domain\Donations\Models;

use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Database\Factories\RecurringDonationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * A monthly gift (FR-16): one Stripe subscription on the charity's own account. Each paid month
 * becomes a Donation.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $campaign_id
 * @property int $amount minor units per month
 * @property string $currency
 * @property string|null $donor_name
 * @property string|null $donor_email
 * @property bool $is_anonymous
 * @property string|null $locale
 * @property string $stripe_subscription_id
 * @property string|null $stripe_customer_id
 * @property string $status active|cancelled
 * @property Carbon|null $cancelled_at
 */
class RecurringDonation extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<RecurringDonationFactory> */
    use HasFactory;

    public const ACTIVE = 'active';

    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'tenant_id',
        'campaign_id',
        'amount',
        'currency',
        'donor_name',
        'donor_email',
        'is_anonymous',
        'locale',
        'stripe_subscription_id',
        'stripe_customer_id',
        'status',
        'cancelled_at',
    ];

    protected $attributes = [
        'status' => self::ACTIVE,
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'is_anonymous' => 'boolean',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function newFactory(): RecurringDonationFactory
    {
        return RecurringDonationFactory::new();
    }

    /**
     * @return BelongsTo<Campaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /**
     * @return HasMany<Donation, $this>
     */
    public function donations(): HasMany
    {
        return $this->hasMany(Donation::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    /**
     * Stop it here (Stripe has stopped it, or the donor asked).
     */
    public function markCancelled(): void
    {
        if ($this->isActive()) {
            $this->forceFill(['status' => self::CANCELLED, 'cancelled_at' => now()])->save();
        }
    }

    /**
     * The "stop my monthly gift" link in each monthly receipt (FR-16). Signed, so nobody can change
     * the id to stop someone else's gift; no expiry, because the gift can run for years.
     */
    public function stopUrl(): string
    {
        return URL::signedRoute('tenant.recurring.stop', [
            'subdomain' => $this->tenant()->value('subdomain'),
            'recurringDonation' => $this->id,
        ]);
    }
}
