<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FR-17 receipts and FR-18 anonymous gifts.
 *
 * - tenants.last_receipt_number: each charity numbers its receipts 1, 2, 3… The row is locked
 *   while a number is taken, so two gifts at the same moment never share one.
 * - donations: the receipt number (unique per charity), the stored PDF and when it was emailed;
 *   `is_anonymous` (name hidden on public pages) and `locale` (language of the receipt).
 * - recurring_donations: the same two donor choices, copied to each month's donation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->unsignedInteger('last_receipt_number')->default(0);
        });

        Schema::table('recurring_donations', function (Blueprint $table) {
            $table->boolean('is_anonymous')->default(false)->after('donor_email');
            $table->string('locale', 10)->nullable()->after('is_anonymous');
        });

        Schema::table('donations', function (Blueprint $table) {
            $table->boolean('is_anonymous')->default(false)->after('donor_email');
            $table->string('locale', 10)->nullable()->after('is_anonymous');
            $table->unsignedInteger('receipt_number')->nullable()->after('stripe_reference');
            $table->string('receipt_path')->nullable()->after('receipt_number');
            $table->timestamp('receipt_sent_at')->nullable()->after('receipt_path');

            $table->unique(['tenant_id', 'receipt_number']);
        });
    }

    public function down(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'receipt_number']);
            $table->dropColumn(['is_anonymous', 'locale', 'receipt_number', 'receipt_path', 'receipt_sent_at']);
        });

        Schema::table('recurring_donations', function (Blueprint $table) {
            $table->dropColumn(['is_anonymous', 'locale']);
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('last_receipt_number');
        });
    }
};
