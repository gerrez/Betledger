<?php

namespace App\Policies;

use App\Models\BankrollTransfer;
use App\Models\User;

class BankrollTransferPolicy
{
    /**
     * Determine whether the user can edit the transfer (also after one of its accounts
     * was deactivated).
     */
    public function update(User $user, BankrollTransfer $transfer): bool
    {
        return $user->id === $transfer->user_id;
    }

    /**
     * Determine whether the user can delete the transfer.
     */
    public function delete(User $user, BankrollTransfer $transfer): bool
    {
        return $user->id === $transfer->user_id;
    }
}
