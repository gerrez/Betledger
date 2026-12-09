<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every account so far is a bookmaker that counts in the total balance.
     */
    public function up(): void
    {
        Schema::table('bookmakers', function (Blueprint $table) {
            $table->string('type')->default('bookmaker');
            $table->boolean('counts_in_total')->default(true);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bookmakers', function (Blueprint $table) {
            $table->dropColumn(['type', 'counts_in_total']);
        });
    }
};
