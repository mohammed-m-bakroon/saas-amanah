<?php

namespace App\Domain\Donations\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A Stripe Connect event about donations, stored once (NFR-03): a second delivery of the same
 * event finds the row and does nothing. Platform table, no tenant_id.
 *
 * @property int $id
 * @property string $stripe_event_id
 * @property string $type
 * @property string|null $stripe_account_id
 * @property array<string, mixed> $payload
 * @property Carbon|null $processed_at
 */
class WebhookEvent extends Model
{
    protected $fillable = [
        'stripe_event_id',
        'type',
        'stripe_account_id',
        'payload',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }
}
