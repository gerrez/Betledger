<?php

namespace App\Policies;

use App\Models\Bookmaker;
use App\Models\User;
use App\Policies\Concerns\HidesOtherUsersRecords;
use Illuminate\Auth\Access\Response;

class BookmakerPolicy
{
    use HidesOtherUsersRecords;

    /**
     * Determine whether the user can edit, deactivate or reactivate the bookmaker.
     */
    public function update(User $user, Bookmaker $bookmaker): Response
    {
        return $this->ownedBy($user, $bookmaker->user_id);
    }
}
