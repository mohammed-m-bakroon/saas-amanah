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

/**
 * @property int $id
 * @property string $name
 * @property string $subdomain
 * @property TenantStatus $status
 * @property string|null $plan
 * @property string|null $stripe_customer_id
 * @property string|null $stripe_account_id
 * @property Carbon|null $trial_ends_at
 * @property array<string, mixed>|null $settings
 */
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'subdomain',
        'status',
        'plan',
        'trial_ends_at',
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
     * The charity's default language for its public site and dashboard.
     */
    public function locale(): string
    {
        $locale = $this->settings['locale'] ?? null;

        return Locale::isSupported($locale) ? $locale : (string) config('app.locale');
    }

    public function url(string $path = '/'): string
    {
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'http';

        return $scheme.'://'.$this->subdomain.'.'.config('tenancy.central_domain').'/'.ltrim($path, '/');
    }
}
