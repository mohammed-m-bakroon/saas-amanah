<?php

namespace App\Domain\Campaigns\Models;

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\User;
use App\Support\Locale;
use Database\Factories\CampaignUpdateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * News posted on a public campaign, shown on its page newest first. Title and body are stored per
 * language ({"ar": …, "en": …}); one language is enough and text() falls back to the other.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $campaign_id
 * @property int|null $user_id
 * @property array<string, string> $title
 * @property array<string, string> $body
 * @property string|null $image_path
 * @property Carbon $created_at
 */
class CampaignUpdate extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<CampaignUpdateFactory> */
    use HasFactory;

    public const IMAGE_DISK = 'public';

    /**
     * tenant_id is fillable on purpose (like Campaign): BelongsToTenant then sees a foreign id and
     * throws, instead of the value being silently dropped.
     */
    protected $fillable = ['tenant_id', 'campaign_id', 'user_id', 'title', 'body', 'image_path'];

    protected function casts(): array
    {
        return [
            'title' => 'array',
            'body' => 'array',
        ];
    }

    protected static function newFactory(): CampaignUpdateFactory
    {
        return CampaignUpdateFactory::new();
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
     * The title or body in the current language, or in the other one when this one is empty.
     */
    public function text(string $field, ?string $locale = null): string
    {
        $values = array_intersect_key((array) $this->getAttribute($field), Locale::supported());
        $locale ??= app()->getLocale();

        if (is_string($values[$locale] ?? null) && $values[$locale] !== '') {
            return $values[$locale];
        }

        return (string) collect($values)->first(fn (mixed $value): bool => is_string($value) && $value !== '', '');
    }

    public function imageUrl(): ?string
    {
        return $this->image_path === null ? null : Storage::disk(self::IMAGE_DISK)->url($this->image_path);
    }
}
