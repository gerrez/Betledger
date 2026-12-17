<?php

namespace App\Policies;

use App\Models\Tag;
use App\Models\User;
use App\Policies\Concerns\HidesOtherUsersRecords;
use Illuminate\Auth\Access\Response;

class TagPolicy
{
    use HidesOtherUsersRecords;

    /**
     * Determine whether the user can rename the tag.
     */
    public function update(User $user, Tag $tag): Response
    {
        return $this->ownedBy($user, $tag->user_id);
    }

    /**
     * Determine whether the user can delete the tag, also while bets use it (4.12).
     */
    public function delete(User $user, Tag $tag): Response
    {
        return $this->ownedBy($user, $tag->user_id);
    }
}
