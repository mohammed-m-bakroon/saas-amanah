<?php

namespace App\Domain\Platform\Models;

use App\Domain\Platform\Enums\AdminActionType;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * FR-24: one Super Admin action (admin activity log). Written only through record(); the admin's
 * and charity's names are copied into `properties`, so an entry still reads after either is gone.
 *
 * @property int $id
 * @property int|null $admin_id
 * @property AdminActionType $action
 * @property int|null $charity_id
 * @property array<string, mixed> $properties
 * @property Carbon $created_at
 * @property-read User|null $admin
 * @property-read Tenant|null $charity
 */
class AdminAction extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    /**
     * @param  array<string, mixed>  $properties
     */
    public static function record(AdminActionType $action, User $admin, ?Tenant $charity, array $properties = []): self
    {
        return self::query()->create([
            'admin_id' => $admin->id,
            'action' => $action,
            'charity_id' => $charity?->id,
            'properties' => array_merge(['admin_name' => $admin->name, 'charity_name' => $charity?->name], $properties),
        ]);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => AdminActionType::class,
            'properties' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function charity(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'charity_id');
    }

    public function sentence(): string
    {
        $admin = $this->admin->name ?? (string) ($this->properties['admin_name'] ?? __('A removed admin'));
        $charity = $this->charity->name ?? (string) ($this->properties['charity_name'] ?? __('a removed charity'));

        return $this->action->sentence($admin, $charity, $this->properties);
    }

    /**
     * Extra line under the sentence (the suspension reason).
     */
    public function details(): ?string
    {
        $reason = $this->properties['reason'] ?? null;

        return is_string($reason) && $reason !== '' ? $reason : null;
    }
}
