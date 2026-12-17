<?php

namespace App\Policies;

use App\Models\Competition;
use App\Models\User;
use App\Policies\Concerns\HidesOtherUsersRecords;
use Illuminate\Auth\Access\Response;

class CompetitionPolicy
{
    use HidesOtherUsersRecords;

    /**
     * Determine whether the user can rename the competition.
     */
    public function update(User $user, Competition $competition): Response
    {
        return $this->ownedBy($user, $competition->user_id);
    }

    /**
     * Determine whether the user can delete the competition (the caller checks that it is unused).
     */
    public function delete(User $user, Competition $competition): Response
    {
        return $this->ownedBy($user, $competition->user_id);
    }
}
