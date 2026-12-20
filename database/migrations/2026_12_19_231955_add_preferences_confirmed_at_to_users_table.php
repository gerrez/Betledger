<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When the user confirmed their base currency and time zone, the first step of the
     * Home setup card (8.8). Accounts that already hold a bookmaker or a bet were set up
     * before the card existed, so they count as confirmed.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('preferences_confirmed_at')->nullable()->after('date_format');
        });

        DB::table('users')
            ->where(fn (Builder $query) => $query
                ->whereExists(fn (Builder $bookmakers) => $bookmakers->select(DB::raw(1))->from('bookmakers')->whereColumn('bookmakers.user_id', 'users.id'))
                ->orWhereExists(fn (Builder $bets) => $bets->select(DB::raw(1))->from('bets')->whereColumn('bets.user_id', 'users.id')))
            ->update(['preferences_confirmed_at' => now()]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('preferences_confirmed_at');
        });
    }
};
