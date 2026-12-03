<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FR-22: tenant_daily_summaries = what each charity received per day and currency (UTC days, like
 * paid_at). The dashboard reads a month from here instead of summing every donation. It is
 * rebuilt from donations (RefreshDailySummary), so it can always be recomputed; filled once here.
 *
 * FR-23: activity_log = who did what in a charity (campaigns, team, settings, exports).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_daily_summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->char('currency', 3);
            $table->unsignedInteger('donations_count');
            $table->unsignedBigInteger('amount_total');
            $table->timestamps();

            $table->unique(['tenant_id', 'date', 'currency']);
        });

        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 50);
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('properties')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'created_at']);
        });

        $now = now();
        DB::table('donations')
            ->selectRaw('tenant_id, DATE(paid_at) as day, currency, COUNT(*) as gifts, SUM(amount) as total')
            ->groupByRaw('tenant_id, DATE(paid_at), currency')
            ->orderBy('tenant_id')
            ->get()
            ->each(fn (object $row) => DB::table('tenant_daily_summaries')->insert([
                'tenant_id' => $row->tenant_id,
                'date' => $row->day,
                'currency' => $row->currency,
                'donations_count' => $row->gifts,
                'amount_total' => $row->total,
                'created_at' => $now,
                'updated_at' => $now,
            ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_log');
        Schema::dropIfExists('tenant_daily_summaries');
    }
};
