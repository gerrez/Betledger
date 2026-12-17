<?php

namespace App\Policies;

use App\Models\Bet;
use App\Models\User;
use App\Policies\Concerns\HidesOtherUsersRecords;
use Illuminate\Auth\Access\Response;

/**
 * Selections and tags are managed through their bet, so this covers them too.
 */
class BetPolicy
{
    use HidesOtherUsersRecords;

    /**
     * Determine whether the user can see the bet.
     */
    public function view(User $user, Bet $bet): Response
    {
        return $this->ownedBy($user, $bet->user_id);
    }

    /**
     * Determine whether the user can edit or settle the bet.
     */
    public function update(User $user, Bet $bet): Response
    {
        return $this->ownedBy($user, $bet->user_id);
    }

    /**
     * Determine whether the user can delete the bet.
     */
    public function delete(User $user, Bet $bet): Response
    {
        return $this->ownedBy($user, $bet->user_id);
    }

    /**
     * Determine whether the user can restore the deleted bet.
     */
    public function restore(User $user, Bet $bet): Response
    {
        return $this->ownedBy($user, $bet->user_id);
    }

    /**
     * Determine whether the user can delete the bet for good.
     */
    public function forceDelete(User $user, Bet $bet): Response
    {
        return $this->ownedBy($user, $bet->user_id);
    }
}
