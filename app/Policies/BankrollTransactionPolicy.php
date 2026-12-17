<?php

namespace App\Policies;

use App\Models\BankrollTransaction;
use App\Models\Bookmaker;
use App\Models\User;
use App\Policies\Concerns\HidesOtherUsersRecords;
use Illuminate\Auth\Access\Response;

class BankrollTransactionPolicy
{
    use HidesOtherUsersRecords;

    /**
     * Determine whether the user can add a transaction at the bookmaker: only at one of
     * their own active bookmakers. Another user's bookmaker is not found; an inactive one
     * of their own is forbidden.
     */
    public function create(User $user, Bookmaker $bookmaker): Response
    {
        $ownership = $this->ownedBy($user, $bookmaker->user_id);

        if ($ownership->denied()) {
            return $ownership;
        }

        return $bookmaker->is_active ? Response::allow() : Response::deny();
    }

    /**
     * Determine whether the user can edit the transaction (also after its bookmaker was
     * deactivated).
     */
    public function update(User $user, BankrollTransaction $transaction): Response
    {
        return $this->ownedBy($user, $transaction->user_id);
    }

    /**
     * Determine whether the user can delete the transaction.
     */
    public function delete(User $user, BankrollTransaction $transaction): Response
    {
        return $this->ownedBy($user, $transaction->user_id);
    }
}
