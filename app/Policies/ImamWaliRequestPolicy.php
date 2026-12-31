<?php

namespace App\Policies;

use App\Models\ImamWaliRequest;
use App\Models\User;

class ImamWaliRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isModerator() || $user->isAdmin();
    }

    public function approve(User $user, ImamWaliRequest $imamRequest): bool
    {
        if (! $user->isModerator() && ! $user->isAdmin()) {
            return false;
        }

        return $imamRequest->ward_id !== $user->id;
    }

    public function reject(User $user, ImamWaliRequest $imamRequest): bool
    {
        if (! $user->isModerator() && ! $user->isAdmin()) {
            return false;
        }

        return $imamRequest->ward_id !== $user->id;
    }
}
