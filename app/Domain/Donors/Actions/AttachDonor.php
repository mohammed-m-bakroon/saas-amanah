<?php

namespace App\Domain\Donors\Actions;

use App\Domain\Donors\Models\Donor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;

/**
 * FR-20: find or create the donor of a new gift by email and count the gift. Called by
 * RecordDonation inside its transaction, so the donor and the donation are stored together.
 * The row is locked while it is updated: two gifts of one donor at the same moment both count.
 */
final class AttachDonor
{
    public function handle(?string $email, ?string $name, Carbon $paidAt): ?Donor
    {
        $email = $email === null ? '' : mb_strtolower(trim($email));
        if ($email === '') {
            return null;
        }

        $donor = $this->lockedDonor($email);

        $donor->name = $name ?? $donor->name;
        $donor->donations_count++;
        $donor->first_donated_at = $donor->first_donated_at === null || $paidAt->lt($donor->first_donated_at) ? $paidAt : $donor->first_donated_at;
        $donor->last_donated_at = $donor->last_donated_at === null || $paidAt->gt($donor->last_donated_at) ? $paidAt : $donor->last_donated_at;
        $donor->save();

        return $donor;
    }

    private function lockedDonor(string $email): Donor
    {
        $existing = Donor::query()->where('email', $email)->lockForUpdate()->first();
        if ($existing !== null) {
            return $existing;
        }

        try {
            return Donor::query()->create(['email' => $email]);
        } catch (UniqueConstraintViolationException) {
            // Another worker created this donor a moment ago.
            return Donor::query()->where('email', $email)->lockForUpdate()->firstOrFail();
        }
    }
}
