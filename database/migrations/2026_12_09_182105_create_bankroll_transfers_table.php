<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('bankroll_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('from_bookmaker_id');
            $table->unsignedBigInteger('to_bookmaker_id');
            $table->unsignedBigInteger('amount_out');
            $table->char('currency_out', 3);
            $table->unsignedBigInteger('amount_in');
            $table->char('currency_in', 3);
            $table->date('occurred_on');
            $table->string('note')->nullable();
            $table->timestamps();

            // Both accounts are referenced together with the owner, so the database itself
            // refuses another user's account (see bankroll_transactions).
            $table->foreign(['from_bookmaker_id', 'user_id'])->references(['id', 'user_id'])->on('bookmakers');
            $table->foreign(['to_bookmaker_id', 'user_id'])->references(['id', 'user_id'])->on('bookmakers');

            $table->index(['user_id', 'from_bookmaker_id', 'occurred_on']);
            $table->index(['user_id', 'to_bookmaker_id', 'occurred_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bankroll_transfers');
    }
};
