<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Each partial cash out of a bet: the amount the bookmaker paid
     * and the part of the stake it cashed out, in minor units of the bet's currency, and
     * when. The rest of the stake stays on and settles by the results.
     */
    public function up(): void
    {
        Schema::create('partial_cash_outs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('bet_id');
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('stake');
            $table->dateTime('cashed_out_at');
            $table->timestamps();

            // The owner is the bet's owner, so the database itself refuses another user's bet.
            $table->foreign(['bet_id', 'user_id'])->references(['id', 'user_id'])->on('bets')->cascadeOnDelete();
            $table->index('bet_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('partial_cash_outs');
    }
};
