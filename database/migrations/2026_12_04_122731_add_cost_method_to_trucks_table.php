<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each truck chooses how its items' Our Cost is set: spread the truck's cost by MSRP share
 * (what every truck did before) or a fixed percentage of each item's MSRP.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trucks', function (Blueprint $table) {
            $table->string('cost_method', 20)->default('spread')->after('shipping_cost');
            $table->decimal('cost_percent', 5, 2)->nullable()->after('cost_method');
        });
    }

    public function down(): void
    {
        Schema::table('trucks', function (Blueprint $table) {
            $table->dropColumn(['cost_method', 'cost_percent']);
        });
    }
};
