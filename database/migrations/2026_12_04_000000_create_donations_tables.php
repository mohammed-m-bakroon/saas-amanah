<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FR-15 / FR-16 and NFR-03 (a donation is never counted twice).
 *
 * - webhook_events: every Stripe Connect event about donations, stored once by its Stripe id
 *   before any work is done. Platform table (no tenant_id): the event names the account.
 * - recurring_donations: a donor's monthly gift (one Stripe subscription on the charity's account).
 * - donations: one row per successful payment. `stripe_reference` (Checkout Session for a one-time
 *   gift, invoice for each monthly payment) is unique, so a payment can only be recorded once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('stripe_event_id')->unique();
            $table->string('type');
            $table->string('stripe_account_id')->nullable();
            $table->json('payload');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('recurring_donations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3);
            $table->string('donor_name')->nullable();
            $table->string('donor_email')->nullable();
            $table->string('stripe_subscription_id')->unique();
            $table->string('stripe_customer_id')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });

        Schema::create('donations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recurring_donation_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3);
            $table->string('frequency', 20);
            $table->string('donor_name')->nullable();
            $table->string('donor_email')->nullable();
            $table->string('stripe_reference')->unique();
            $table->timestamp('paid_at');
            $table->timestamps();

            $table->index(['tenant_id', 'created_at']);
            $table->index(['tenant_id', 'campaign_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('donations');
        Schema::dropIfExists('recurring_donations');
        Schema::dropIfExists('webhook_events');
    }
};
