<?php

namespace App\Domain\Reporting\Models;

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Database\Factories\DailySummaryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * FR-22: what a charity received on one (UTC) day in one currency. Only RefreshDailySummary
 * writes these, always from the donations themselves.
 *
 * @property int $id
 * @property int $tenant_id
 * @property Carbon $date
 * @property string $currency
 * @property int $donations_count
 * @property int $amount_total minor units of `currency`
 */
class DailySummary extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<DailySummaryFactory> */
    use HasFactory;

    protected $table = 'tenant_daily_summaries';

    protected $fillable = [
        'tenant_id',
        'date',
        'currency',
        'donations_count',
        'amount_total',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'donations_count' => 'integer',
            'amount_total' => 'integer',
        ];
    }

    protected static function newFactory(): DailySummaryFactory
    {
        return DailySummaryFactory::new();
    }
}
