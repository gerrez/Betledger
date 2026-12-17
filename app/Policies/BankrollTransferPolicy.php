<?php

namespace App\Policies;

use App\Models\BankrollTransfer;
use App\Models\User;
use App\Policies\Concerns\HidesOtherUsersRecords;
use Illuminate\Auth\Access\Response;

class BankrollTransferPolicy
{
    use HidesOtherUsersRecords;

    /**
     * Determine whether the user can edit the transfer (also after one of its accounts
     * was deactivated).
     */
    public function update(User $user, BankrollTransfer $transfer): Response
    {
        return $this->ownedBy($user, $transfer->user_id);
    }

    /**
     * Determine whether the user can delete the transfer.
     */
    public function delete(User $user, BankrollTransfer $transfer): Response
    {
        return $this->ownedBy($user, $transfer->user_id);
    }
}
