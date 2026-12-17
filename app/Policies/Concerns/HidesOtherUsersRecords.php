<?php

namespace App\Policies\Concerns;

use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Another user's record is refused with 404, as if it didn't exist, so the answer
 * doesn't confirm that the id is in use (8.12).
 */
trait HidesOtherUsersRecords
{
    protected function ownedBy(User $user, int $ownerId): Response
    {
        return $user->id === $ownerId ? Response::allow() : Response::denyAsNotFound();
    }
}
