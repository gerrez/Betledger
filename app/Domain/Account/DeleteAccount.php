<?php

namespace App\Domain\Account;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Delete a user's account and everything it owns. The database removes the rows that
 * reference the user through `user_id` foreign keys (bets, lists, accounts, transfers,
 * …); Sanctum's API tokens point at their user without a foreign key, so they are
 * deleted here, in the same transaction.
 */
final class DeleteAccount
{
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $user->tokens()->delete();
            $user->delete();
        });
    }
}
