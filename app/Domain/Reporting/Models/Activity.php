<?php

namespace App\Domain\Reporting\Models;

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Reporting\Enums\ActivityAction;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\User;
use Database\Factories\ActivityFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * FR-23: one entry of the charity's activity log. Written only by ActivityLog. Details are copied
 * at the time (campaign title, email, role), so the entry still reads right after the campaign or
 * the member is gone.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $user_id
 * @property ActivityAction $action
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property array<string, mixed>|null $properties
 * @property Carbon $created_at
 */
class Activity extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<ActivityFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'activity_log';

    protected $fillable = [
        'tenant_id',
        'user_id',
        'action',
        'subject_type',
        'subject_id',
        'properties',
    ];

    protected function casts(): array
    {
        return [
            'action' => ActivityAction::class,
            'properties' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function newFactory(): ActivityFactory
    {
        return ActivityFactory::new();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The entry as a sentence in the current language: "Huda published the campaign “Winter clothes”."
     */
    public function sentence(): string
    {
        $properties = $this->properties ?? [];
        $title = $properties['title'] ?? '';
        if (is_array($title)) {
            $title = $title[app()->getLocale()] ?? collect($title)->filter()->first() ?? '';
        }
        $role = TenantRole::tryFrom((string) ($properties['role'] ?? ''));

        return $this->action->sentence([
            'user' => $this->user !== null ? $this->user->name : __('A former member'),
            'title' => (string) $title,
            'name' => (string) ($properties['name'] ?? ''),
            'email' => (string) ($properties['email'] ?? ''),
            'role' => $role !== null ? $role->label() : '',
            'from' => (string) ($properties['from'] ?? ''),
            'to' => (string) ($properties['to'] ?? ''),
        ]);
    }
}
