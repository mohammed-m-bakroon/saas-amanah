<?php

namespace App\Domain\Tenancy\Models;

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Billing\Plan;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\SiteContent;
use App\Domain\Tenancy\TenantManager;
use App\Models\User;
use App\Support\Locale;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Laravel\Cashier\Billable;

/**
 * @property int $id
 * @property string $name
 * @property string $subdomain
 * @property TenantStatus $status
 * @property string|null $plan
 * @property string|null $stripe_id Stripe customer (Cashier)
 * @property string|null $pm_type
 * @property string|null $pm_last_four
 * @property string|null $stripe_account_id Stripe Connect account that receives donations (FR-19)
 * @property bool $stripe_details_submitted
 * @property bool $stripe_charges_enabled
 * @property bool $stripe_payouts_enabled
 * @property Carbon|null $trial_ends_at
 * @property Carbon|null $past_due_at When the subscription payment first failed (FR-10)
 * @property Carbon|null $suspended_at When a Super Admin suspended the charity (FR-24)
 * @property string|null $suspension_reason Why, as told to the Owners (FR-24)
 * @property Carbon|null $onboarded_at
 * @property int $last_receipt_number last donation receipt number given (FR-17)
 * @property array<string, mixed>|null $settings
 */
class Tenant extends Model
{
    /** The charity is Cashier's customer: it pays the subscription, not a user (FR-06). */
    use Billable;

    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    /** Brand colors are stored as #rrggbb only: they are printed into a <style> tag. */
    public const HEX_COLOR = '/^#[0-9a-fA-F]{6}$/';

    public const DEFAULT_PRIMARY_COLOR = '#047857';

    public const DEFAULT_SECONDARY_COLOR = '#f59e0b';

    /** Dark text used on light brand colors (the Amanah foreground token). */
    public const DARK_TEXT_COLOR = '#0f172a';

    /** Where uploaded logos go, on the `public` disk. */
    public const LOGO_DISK = 'public';

    protected $fillable = [
        'name',
        'subdomain',
        'status',
        'plan',
        'trial_ends_at',
        'onboarded_at',
        'settings',
    ];

    protected $attributes = [
        'status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'trial_ends_at' => 'datetime',
            'past_due_at' => 'datetime',
            'suspended_at' => 'datetime',
            'stripe_details_submitted' => 'boolean',
            'stripe_charges_enabled' => 'boolean',
            'stripe_payouts_enabled' => 'boolean',
            'onboarded_at' => 'datetime',
            'settings' => 'array',
        ];
    }

    protected static function newFactory(): TenantFactory
    {
        return TenantFactory::new();
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /**
     * The charity's Owners. Roles belong to a charity, so they are read with this charity bound.
     *
     * @return Collection<int, User>
     */
    public function owners(): Collection
    {
        return app(TenantManager::class)->runAs($this, fn (): Collection => $this->users()->role(TenantRole::Owner->value)->get());
    }

    public function isReadOnly(): bool
    {
        return $this->status === TenantStatus::ReadOnly;
    }

    /**
     * FR-19: donors can pay this charity (its Stripe account is connected and may take payments).
     */
    public function acceptsDonations(): bool
    {
        return $this->stripe_account_id !== null && $this->stripe_charges_enabled;
    }

    /**
     * The plan whose limits apply now: the subscribed plan (also while a payment is
     * past due, see FR-10), the trial plan during the free trial, otherwise none.
     */
    public function currentPlan(): ?Plan
    {
        $subscription = $this->subscription();

        if ($subscription?->valid()) {
            $product = $subscription->items->first()?->getAttribute('stripe_product');

            return Plan::forProduct(is_string($product) ? $product : null);
        }

        return $this->onGenericTrial() ? Plan::find((string) config('billing.trial_plan')) : null;
    }

    public function isOnboarded(): bool
    {
        return $this->onboarded_at !== null;
    }

    /**
     * Merge values into the settings JSON and save.
     *
     * @param  array<string, mixed>  $values
     */
    public function mergeSettings(array $values): void
    {
        $this->settings = array_merge($this->settings ?? [], $values);
        $this->save();
    }

    /**
     * The charity's default language for its public site and dashboard.
     */
    public function locale(): string
    {
        $locale = $this->settings['locale'] ?? null;

        return Locale::isSupported($locale) ? $locale : (string) config('app.locale');
    }

    /**
     * ISO 4217 code donations are collected in.
     */
    public function currency(): string
    {
        $currency = $this->settings['currency'] ?? null;

        return is_string($currency) && array_key_exists($currency, (array) config('tenancy.currencies'))
            ? $currency
            : (string) config('tenancy.default_currency');
    }

    public function primaryColor(): string
    {
        return $this->colorSetting('primary_color', self::DEFAULT_PRIMARY_COLOR);
    }

    public function secondaryColor(): string
    {
        return $this->colorSetting('secondary_color', self::DEFAULT_SECONDARY_COLOR);
    }

    /**
     * Text color for anything placed on the brand primary color: dark slate or white,
     * whichever contrasts more (WCAG relative luminance). A charity can pick any color,
     * so this is never hard-coded to white.
     */
    public function brandTextColor(): string
    {
        $luminance = self::luminance($this->primaryColor());
        $onWhite = 1.05 / ($luminance + 0.05);
        $onDark = ($luminance + 0.05) / (self::luminance(self::DARK_TEXT_COLOR) + 0.05);

        return $onDark > $onWhite ? self::DARK_TEXT_COLOR : '#ffffff';
    }

    /**
     * Public site content (cover, texts, impact numbers, contact, section order).
     */
    public function site(): SiteContent
    {
        return SiteContent::fromSettings($this->settings);
    }

    public function logoPath(): ?string
    {
        $path = $this->settings['logo_path'] ?? null;

        return is_string($path) && $path !== '' ? $path : null;
    }

    public function logoUrl(): ?string
    {
        $path = $this->logoPath();

        return $path === null ? null : Storage::disk(self::LOGO_DISK)->url($path);
    }

    public function url(string $path = '/'): string
    {
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'http';

        return $scheme.'://'.$this->subdomain.'.'.config('tenancy.central_domain').'/'.ltrim($path, '/');
    }

    /**
     * WCAG 2 relative luminance of a #rrggbb color.
     */
    private static function luminance(string $hex): float
    {
        $channels = array_map(function (string $pair): float {
            $value = hexdec($pair) / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 1), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    /**
     * Never trust the stored value blindly: anything that is not #rrggbb falls back.
     */
    private function colorSetting(string $key, string $default): string
    {
        $color = $this->settings[$key] ?? null;

        return is_string($color) && preg_match(self::HEX_COLOR, $color) === 1 ? strtolower($color) : $default;
    }
}
