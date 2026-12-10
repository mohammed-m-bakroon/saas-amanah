<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Peer-to-peer: the name a supporter shows on their page ("The Mostafa family"). Empty = the account name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fundraisers', function (Blueprint $table) {
            $table->string('display_name', 60)->nullable()->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('fundraisers', function (Blueprint $table) {
            $table->dropColumn('display_name');
        });
    }
};
