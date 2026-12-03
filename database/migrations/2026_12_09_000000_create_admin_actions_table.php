<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FR-24: what Super Admins did on the platform (suspend, reactivate, view a dashboard, extend a
 * trial). A platform table, not charity data: the charity is `charity_id`, not `tenant_id`, so
 * it is never scoped to a bound charity. Append-only (no updated_at).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 40);
            $table->foreignId('charity_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->json('properties')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_actions');
    }
};
