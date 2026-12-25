<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Existing accounts get automatic updates too: they are on by
     * default (4.7).
     */
    public function up(): void
    {
        Schema::table('bookmakers', function (Blueprint $table) {
            $table->boolean('rate_updates_automatically')->default(true);
            // The date of the ECB rates the current rate comes from; null for a typed rate.
            $table->date('rate_updated_on')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bookmakers', function (Blueprint $table) {
            $table->dropColumn(['rate_updates_automatically', 'rate_updated_on']);
        });
    }
};
