<?php

namespace App\Policies;

use App\Models\Sport;
use App\Models\User;
use App\Policies\Concerns\HidesOtherUsersRecords;
use Illuminate\Auth\Access\Response;

class SportPolicy
{
    use HidesOtherUsersRecords;

    /**
     * Determine whether the user can rename the sport.
     */
    public function update(User $user, Sport $sport): Response
    {
        return $this->ownedBy($user, $sport->user_id);
    }

    /**
     * Determine whether the user can delete the sport (the caller checks that it is unused).
     */
    public function delete(User $user, Sport $sport): Response
    {
        return $this->ownedBy($user, $sport->user_id);
    }
}
