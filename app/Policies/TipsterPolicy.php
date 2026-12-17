<?php

namespace App\Policies;

use App\Models\Tipster;
use App\Models\User;
use App\Policies\Concerns\HidesOtherUsersRecords;
use Illuminate\Auth\Access\Response;

class TipsterPolicy
{
    use HidesOtherUsersRecords;

    /**
     * Determine whether the user can rename the tipster.
     */
    public function update(User $user, Tipster $tipster): Response
    {
        return $this->ownedBy($user, $tipster->user_id);
    }

    /**
     * Determine whether the user can delete the tipster (the caller checks that it is unused).
     */
    public function delete(User $user, Tipster $tipster): Response
    {
        return $this->ownedBy($user, $tipster->user_id);
    }
}
