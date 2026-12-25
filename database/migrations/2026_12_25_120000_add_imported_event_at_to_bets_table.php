<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. The updates are single statements in plain SQL, so no bets are
     * loaded and they work the same on SQLite and Postgres.
     */
    public function up(): void
    {
        Schema::table('bets', function (Blueprint $table) {
            // The instant an imported bet was imported with, so its event date can be worked out again.
            $table->dateTime('imported_event_at')->nullable()->after('event_at');
        });

        DB::table('bets')
            ->whereNotNull('external_ref')
            ->update(['imported_event_at' => DB::raw('event_at')]);

        // A bet cashed out before its event counts on the cash out (App\Domain\Bets\EventDate).
        DB::table('bets')
            ->whereNotNull('cash_out_amount')
            ->whereColumn('settled_at', '<', 'event_at')
            ->update(['event_at' => DB::raw('case when settled_at < placed_at then placed_at else settled_at end')]);
    }

    /**
     * Reverse the migrations: cashed-out bets count on their event again.
     */
    public function down(): void
    {
        DB::table('bets')
            ->whereNotNull('cash_out_amount')
            ->update(['event_at' => DB::raw('coalesce((select max(event_starts_at) from selections where selections.bet_id = bets.id), imported_event_at, placed_at)')]);

        DB::table('bets')
            ->whereNotNull('cash_out_amount')
            ->whereColumn('event_at', '<', 'placed_at')
            ->update(['event_at' => DB::raw('placed_at')]);

        Schema::table('bets', function (Blueprint $table) {
            $table->dropColumn('imported_event_at');
        });
    }
};
