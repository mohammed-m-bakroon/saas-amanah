<?php

namespace App\Models;

use App\Domain\Fundraising\Models\Fundraiser;
use App\Domain\Tenancy\Models\Tenant;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

/**
 * Users are global: one account can belong to several charities (tenant_user).
 * Roles are per charity (spatie teams mode, team = tenant_id).
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $locale
 * @property bool $is_super_admin
 */
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * isMemberOf() answers for this request, by charity id. Not stored; cleared by forgetMemberships().
     *
     * @var array<int, bool>
     */
    private array $memberships = [];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'locale',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_super_admin' => 'boolean',
        ];
    }

    /**
     * FR-24: Amanah staff who run the platform panel. Set only with `platform:admin`, never
     * mass assigned.
     */
    public function isSuperAdmin(): bool
    {
        // (bool): a model created in this request has no value until it is read back.
        return (bool) $this->is_super_admin;
    }

    /**
     * @return BelongsToMany<Tenant, $this>
     */
    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class)->withTimestamps();
    }

    public function isMemberOf(Tenant $tenant): bool
    {
        // Asked by the middleware and by every policy of the menu: one query per charity (NFR-02).
        return $this->memberships[(int) $tenant->getKey()] ??= $this->tenants()->whereKey($tenant->getKey())->exists();
    }

    /**
     * Call after adding this user to a charity or removing them, so isMemberOf() asks again.
     */
    public function forgetMemberships(): void
    {
        $this->memberships = [];
    }

    /**
     * Where to send the user after login or verification.
     */
    public function homeUrl(): string
    {
        if (! $this->hasVerifiedEmail()) {
            return route('verification.notice');
        }

        if ($this->isSuperAdmin()) {
            return route('admin.overview');
        }

        $tenants = $this->tenants()->orderBy('tenants.id')->limit(2)->get();

        return match ($tenants->count()) {
            // A supporter (no charity of their own): their fundraising pages, if they made any.
            0 => Fundraiser::existsForUser($this) ? route('my-fundraisers') : route('home'),
            1 => $tenants->first()->url('dashboard'),
            default => route('charities'), // FR-05: let them choose
        };
    }

    /**
     * Notifications (verification, invitations, receipts) go out in this language.
     */
    public function preferredLocale(): ?string
    {
        return $this->locale;
    }
}
