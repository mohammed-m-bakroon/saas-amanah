<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Peer-to-peer fundraising: a supporter's own page under a campaign ("Ahmed's winter challenge").
     * Gifts made on it go to the charity like every gift and count toward both the page and the campaign.
     *
     * The campaign decides whether supporters may start pages (off by default) and whether a new page
     * waits for the charity's approval (on by default).
     */
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->boolean('fundraising_enabled')->default(false)->after('raised_amount');
            $table->boolean('fundraisers_need_approval')->default(true)->after('fundraising_enabled');
        });

        Schema::create('fundraisers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 80);
            $table->string('title', 120);
            $table->text('story');
            $table->unsignedBigInteger('goal_amount');
            $table->unsignedBigInteger('raised_amount')->default(0);
            $table->unsignedInteger('donations_count')->default(0);
            $table->char('currency', 3);
            $table->string('status', 16)->default('pending');
            $table->timestamps();

            $table->unique(['tenant_id', 'slug']);
            // One page per supporter per campaign.
            $table->unique(['campaign_id', 'user_id']);
            $table->index(['tenant_id', 'campaign_id', 'status', 'raised_amount']);
        });

        Schema::table('donations', function (Blueprint $table) {
            $table->foreignId('fundraiser_id')->nullable()->after('recurring_donation_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('fundraiser_id');
        });

        Schema::dropIfExists('fundraisers');

        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropColumn(['fundraising_enabled', 'fundraisers_need_approval']);
        });
    }
};
