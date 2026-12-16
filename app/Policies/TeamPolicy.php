<?php

namespace App\Policies;

use App\Models\Team;
use App\Models\User;
use App\Policies\Concerns\HidesOtherUsersRecords;
use Illuminate\Auth\Access\Response;

class TeamPolicy
{
    use HidesOtherUsersRecords;

    /**
     * Determine whether the user can rename the team.
     */
    public function update(User $user, Team $team): Response
    {
        return $this->ownedBy($user, $team->user_id);
    }

    /**
     * Determine whether the user can delete the team (the caller checks that it is unused).
     */
    public function delete(User $user, Team $team): Response
    {
        return $this->ownedBy($user, $team->user_id);
    }
}
