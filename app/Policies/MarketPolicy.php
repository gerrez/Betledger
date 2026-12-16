<?php

namespace App\Policies;

use App\Models\Market;
use App\Models\User;
use App\Policies\Concerns\HidesOtherUsersRecords;
use Illuminate\Auth\Access\Response;

class MarketPolicy
{
    use HidesOtherUsersRecords;

    /**
     * Determine whether the user can rename the market.
     */
    public function update(User $user, Market $market): Response
    {
        return $this->ownedBy($user, $market->user_id);
    }

    /**
     * Determine whether the user can delete the market (the caller checks that it is unused).
     */
    public function delete(User $user, Market $market): Response
    {
        return $this->ownedBy($user, $market->user_id);
    }
}
