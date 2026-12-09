<?php

namespace App\Domain\Fundraising\Models;

use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Fundraising\Enums\FundraiserStatus;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\User;
use Database\Factories\FundraiserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Peer-to-peer fundraising: a supporter's own page under one campaign. The supporter writes the title and
 * story in their own words (one language) and sets a personal goal in the campaign's currency.
 *
 * The money never passes through the supporter: gifts on the page are ordinary donations to the charity
 * (Stripe Checkout on its own account) that carry the page's id. RecordDonation adds them to this page's
 * `raised_amount` / `donations_count` and to the campaign's total in the same transaction.
 *
 * `status`, `raised_amount` and `donations_count` are not mass assignable.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $campaign_id
 * @property int $user_id
 * @property string $slug
 * @property string $title
 * @property string $story
 * @property int $goal_amount minor units of `currency`
 * @property int $raised_amount
 * @property int $donations_count
 * @property string $currency
 * @property FundraiserStatus $status
 * @property Carbon $created_at
 * @property-read Campaign $campaign
 * @property-read User $user
 */
class Fundraiser extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<FundraiserFactory> */
    use HasFactory;

    /** Length of the random part of the page address. */
    private const SLUG_SUFFIX = 6;

    protected $fillable = [
        'tenant_id',
        'campaign_id',
        'user_id',
        'slug',
        'title',
        'story',
        'goal_amount',
        'currency',
    ];

    protected $attributes = [
        'status' => 'pending',
        'raised_amount' => 0,
        'donations_count' => 0,
    ];

    protected function casts(): array
    {
        return [
            'status' => FundraiserStatus::class,
            'goal_amount' => 'integer',
            'raised_amount' => 'integer',
            'donations_count' => 'integer',
        ];
    }

    protected static function newFactory(): FundraiserFactory
    {
        return FundraiserFactory::new();
    }

    /**
     * @return BelongsTo<Campaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * A readable, hard-to-guess address: "ahmed-ali-k3x9qa". The random part keeps two supporters with
     * the same name apart and stops anyone from walking through pages by number.
     */
    public static function newSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 40, '');
        $base = trim($base, '-') === '' ? 'fundraiser' : trim($base, '-');

        do {
            $slug = $base.'-'.Str::lower(Str::random(self::SLUG_SUFFIX));
        } while (self::query()->where('slug', $slug)->exists());

        return $slug;
    }

    public function isOwnedBy(?User $user): bool
    {
        return $user !== null && $user->id === $this->user_id;
    }

    /**
     * Pending and hidden pages exist only for their owner.
     */
    public function isVisibleTo(?User $user): bool
    {
        return $this->status->isPublic() || $this->isOwnedBy($user);
    }

    /**
     * Gifts are possible on a live page while its campaign takes donations.
     */
    public function acceptsDonations(): bool
    {
        return $this->status === FundraiserStatus::Live && $this->campaign->isOpenForDonations();
    }

    /**
     * Progress toward the supporter's own goal, 0–100.
     */
    public function progressPercent(): int
    {
        if ($this->goal_amount <= 0) {
            return 0;
        }

        return (int) min(100, intdiv($this->raised_amount * 100, $this->goal_amount));
    }
}
