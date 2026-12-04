<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Where a recorded change came from: null for the admin site (and every row before this),
     * "api" plus the token's name for changes made with an API token.
     */
    public function up(): void
    {
        Schema::table('user_actions', function (Blueprint $table) {
            $table->string('source', 20)->nullable()->index();
            $table->string('api_token_name')->nullable();
        });

        Schema::table('inventory_status_histories', function (Blueprint $table) {
            $table->string('source', 20)->nullable();
            $table->string('api_token_name')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('user_actions', function (Blueprint $table) {
            $table->dropIndex(['source']);
            $table->dropColumn(['source', 'api_token_name']);
        });

        Schema::table('inventory_status_histories', function (Blueprint $table) {
            $table->dropColumn(['source', 'api_token_name']);
        });
    }
};
