<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * FR-11..13: campaigns. Title/description hold one value per language (JSON).
     * Amounts are integer minor units of `currency`; `raised_amount` is a running
     * total kept by donations so the progress bar never needs SUM().
     */
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->json('title');
            $table->json('description');
            $table->string('image_path')->nullable();
            $table->unsignedBigInteger('goal_amount');
            $table->unsignedBigInteger('raised_amount')->default(0);
            $table->char('currency', 3);
            $table->string('status', 20)->default('draft');
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaigns');
    }
};
