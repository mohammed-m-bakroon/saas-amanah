<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FR-20: one donor per email per charity, kept up to date by RecordDonation. Totals are summed
 * from donations (they can be in more than one currency); the donor row keeps what the list sorts
 * and shows without summing: the latest name, the number of gifts, first and last gift.
 * Gifts recorded before this migration are linked here once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('donors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('name')->nullable();
            $table->unsignedInteger('donations_count')->default(0);
            $table->timestamp('first_donated_at')->nullable();
            $table->timestamp('last_donated_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'email']);
            $table->index(['tenant_id', 'last_donated_at']);
        });

        Schema::table('donations', function (Blueprint $table) {
            $table->foreignId('donor_id')->nullable()->after('campaign_id')->constrained()->nullOnDelete();
            $table->index(['tenant_id', 'paid_at']);
        });

        $this->linkExistingDonations();
    }

    public function down(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'paid_at']);
            $table->dropConstrainedForeignId('donor_id');
        });

        Schema::dropIfExists('donors');
    }

    /**
     * Query builder only: models would need a bound tenant.
     */
    private function linkExistingDonations(): void
    {
        DB::table('donations')->whereNotNull('donor_email')->orderBy('id')->each(function (object $donation): void {
            $email = mb_strtolower(trim((string) $donation->donor_email));
            $donor = DB::table('donors')->where('tenant_id', $donation->tenant_id)->where('email', $email)->first();

            if ($donor === null) {
                $donorId = DB::table('donors')->insertGetId([
                    'tenant_id' => $donation->tenant_id,
                    'email' => $email,
                    'name' => $donation->donor_name,
                    'donations_count' => 1,
                    'first_donated_at' => $donation->paid_at,
                    'last_donated_at' => $donation->paid_at,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                $donorId = $donor->id;
                DB::table('donors')->where('id', $donorId)->update([
                    'name' => $donation->donor_name ?? $donor->name,
                    'donations_count' => $donor->donations_count + 1,
                    'last_donated_at' => $donation->paid_at,
                    'updated_at' => now(),
                ]);
            }

            DB::table('donations')->where('id', $donation->id)->update(['donor_id' => $donorId]);
        });
    }
};
