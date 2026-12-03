<?php

namespace App\Domain\Donors\Models;

use App\Domain\Donations\Models\Donation;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Database\Factories\DonorFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * FR-20: a person who gave to the charity, one per email (stored lower-case). Created and kept up
 * to date by RecordDonation through AttachDonor. The charity sees the real name, also of donors who
 * asked to stay anonymous on public pages.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $email
 * @property string|null $name
 * @property int $donations_count
 * @property Carbon|null $first_donated_at
 * @property Carbon|null $last_donated_at
 */
class Donor extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<DonorFactory> */
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'email',
        'name',
    ];

    protected $attributes = [
        'donations_count' => 0,
    ];

    protected function casts(): array
    {
        return [
            'donations_count' => 'integer',
            'first_donated_at' => 'datetime',
            'last_donated_at' => 'datetime',
        ];
    }

    protected static function newFactory(): DonorFactory
    {
        return DonorFactory::new();
    }

    /**
     * @return HasMany<Donation, $this>
     */
    public function donations(): HasMany
    {
        return $this->hasMany(Donation::class);
    }
}
