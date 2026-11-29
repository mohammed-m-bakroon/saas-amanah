<?php

namespace App\Domain\Accounts\Models;

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * FR-04: an invitation to join a charity with a role.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $email
 * @property TenantRole $role
 * @property int|null $invited_by
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 */
class Invitation extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'email',
        'role',
        'invited_by',
        'expires_at',
        'accepted_at',
    ];

    protected function casts(): array
    {
        return [
            'role' => TenantRole::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function isAccepted(): bool
    {
        return $this->accepted_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isPending(): bool
    {
        return ! $this->isAccepted() && ! $this->isExpired();
    }

    public function isFor(User $user): bool
    {
        return Str::lower($user->email) === Str::lower($this->email);
    }

    /**
     * Signed link on the charity's own subdomain; the signature covers the host,
     * so the link cannot be replayed on another charity or tampered with.
     *
     * Expiry is enforced from `expires_at` (not in the signature) so an old link
     * shows a friendly "expired, ask for a new one" page instead of a bare 403,
     * and resending an invitation extends the same link.
     */
    public function acceptUrl(): string
    {
        return URL::signedRoute('tenant.invitations.show', [
            'subdomain' => $this->tenant()->value('subdomain'),
            'invitation' => $this->id,
        ]);
    }
}
