<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NFR-02 (Week 8), found with 500k load-test donations:
 * - donations.paid_at: the admin "Latest donations" read every row to sort (890 ms) — the
 *   index (with the id InnoDB adds to it) serves ORDER BY paid_at DESC, id DESC directly;
 * - donors (tenant_id, first_donated_at): "new donors this month" on the dashboard;
 * - tenant_daily_summaries.date: platform 30-day totals and top charities read every charity's days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            $table->index('paid_at');
        });

        Schema::table('donors', function (Blueprint $table) {
            $table->index(['tenant_id', 'first_donated_at']);
        });

        Schema::table('tenant_daily_summaries', function (Blueprint $table) {
            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::table('tenant_daily_summaries', function (Blueprint $table) {
            $table->dropIndex(['date']);
        });

        Schema::table('donors', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'first_donated_at']);
        });

        Schema::table('donations', function (Blueprint $table) {
            $table->dropIndex(['paid_at']);
        });
    }
};
