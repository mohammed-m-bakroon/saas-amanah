<?php

namespace App\Domain\Campaigns\Models;

use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Exceptions\InvalidCampaignTransition;
use App\Domain\Fundraising\Models\Fundraiser;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Database\Factories\CampaignFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Spatie\Translatable\HasTranslations;

/**
 * FR-11..13: a fundraising campaign of one charity.
 *
 * Title and description are stored per language ({"ar": …, "en": …}); reading
 * `$campaign->title` returns the current locale. Money is in minor units of
 * `currency`, which is copied from the charity when the campaign is created so
 * a later currency change never re-values existing goals.
 *
 * `status` and `raised_amount` are not mass assignable: status only changes
 * through transitionTo(), and raised_amount only through donations (Week 6).
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $title
 * @property string $description
 * @property string|null $image_path
 * @property int $goal_amount
 * @property int $raised_amount
 * @property string $currency
 * @property CampaignStatus $status
 * @property Carbon|null $ends_at
 * @property bool $fundraising_enabled supporters may start their own pages (peer-to-peer)
 * @property bool $fundraisers_need_approval a new supporter page waits for the charity's approval
 * @property-read int|null $pending_fundraisers_count with Campaigns' withCount() only
 * @property Carbon $created_at
 */
class Campaign extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<CampaignFactory> */
    use HasFactory;

    use HasTranslations;

    public const IMAGE_DISK = 'public';

    /** @var list<string> */
    public array $translatable = ['title', 'description'];

    /**
     * tenant_id is fillable on purpose (like Invitation): BelongsToTenant then sees a
     * foreign id and throws, instead of the value being silently dropped.
     */
    protected $fillable = [
        'tenant_id',
        'title',
        'description',
        'image_path',
        'goal_amount',
        'currency',
        'ends_at',
        'fundraising_enabled',
        'fundraisers_need_approval',
    ];

    protected $attributes = [
        'status' => 'draft',
        'raised_amount' => 0,
        'fundraising_enabled' => false,
        'fundraisers_need_approval' => true,
    ];

    protected function casts(): array
    {
        return [
            'status' => CampaignStatus::class,
            'goal_amount' => 'integer',
            'raised_amount' => 'integer',
            'ends_at' => 'datetime',
            'fundraising_enabled' => 'boolean',
            'fundraisers_need_approval' => 'boolean',
        ];
    }

    protected static function newFactory(): CampaignFactory
    {
        return CampaignFactory::new();
    }

    /**
     * Supporters' own pages under this campaign (peer-to-peer).
     *
     * @return HasMany<Fundraiser, $this>
     */
    public function fundraisers(): HasMany
    {
        return $this->hasMany(Fundraiser::class);
    }

    /**
     * Move to the next status (FR-12). A campaign whose end date has passed
     * cannot be published.
     *
     * @throws InvalidCampaignTransition
     */
    public function transitionTo(CampaignStatus $status): void
    {
        if (! $this->status->canTransitionTo($status)) {
            throw InvalidCampaignTransition::between($this->status, $status);
        }

        if ($status === CampaignStatus::Published && $this->ends_at?->isPast()) {
            throw InvalidCampaignTransition::ended();
        }

        $this->status = $status;
        $this->save();
    }

    /**
     * FR-13: progress from the stored total (never a SUM over donations), 0–100.
     */
    public function progressPercent(): int
    {
        if ($this->goal_amount <= 0) {
            return 0;
        }

        return (int) min(100, intdiv($this->raised_amount * 100, $this->goal_amount));
    }

    /**
     * Donors can give to published campaigns whose end date has not passed (FR-14).
     */
    public function isOpenForDonations(): bool
    {
        return $this->status === CampaignStatus::Published && ! ($this->ends_at?->isPast() ?? false);
    }

    /**
     * Supporters can start a fundraising page while the campaign takes donations and the charity turned
     * fundraising on. The charity's plan is checked separately (PlanLimits::allowsFundraising()).
     */
    public function isOpenForFundraisers(): bool
    {
        return $this->fundraising_enabled && $this->isOpenForDonations();
    }

    /**
     * Shown on the public site: published campaigns, and completed ones (so donors can see what was achieved).
     */
    public function isPublic(): bool
    {
        return in_array($this->status, [CampaignStatus::Published, CampaignStatus::Completed], true);
    }

    /**
     * Whole days left until `ends_at` (0 on the last day), or null when the campaign has no end date or has ended.
     */
    public function daysLeft(): ?int
    {
        if ($this->ends_at === null || $this->ends_at->isPast()) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays($this->ends_at->copy()->startOfDay());
    }

    public function imageUrl(): ?string
    {
        return $this->image_path === null ? null : Storage::disk(self::IMAGE_DISK)->url($this->image_path);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', CampaignStatus::Published);
    }
}
