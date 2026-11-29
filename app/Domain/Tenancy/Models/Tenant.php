<?php

namespace App\Domain\Tenancy\Models;

use App\Domain\Tenancy\Enums\TenantStatus;
use App\Models\User;
use App\Support\Locale;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $name
 * @property string $subdomain
 * @property TenantStatus $status
 * @property string|null $plan
 * @property string|null $stripe_customer_id
 * @property string|null $stripe_account_id
 * @property Carbon|null $trial_ends_at
 * @property Carbon|null $onboarded_at
 * @property array<string, mixed>|null $settings
 */
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    /** Brand colors are stored as #rrggbb only: they are printed into a <style> tag. */
    public const HEX_COLOR = '/^#[0-9a-fA-F]{6}$/';

    public const DEFAULT_PRIMARY_COLOR = '#047857';

    public const DEFAULT_SECONDARY_COLOR = '#f59e0b';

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
     * Never trust the stored value blindly: anything that is not #rrggbb falls back.
     */
    private function colorSetting(string $key, string $default): string
    {
        $color = $this->settings[$key] ?? null;

        return is_string($color) && preg_match(self::HEX_COLOR, $color) === 1 ? strtolower($color) : $default;
    }
}
