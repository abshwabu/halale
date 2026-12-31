<?php

namespace App\Policies;

use App\Models\SupervisedChatMessage;
use App\Models\User;

class SupervisedChatMessagePolicy
{
    public function viewHeld(User $user): bool
    {
        return $user->isModerator() || $user->isAdmin();
    }

    public function moderate(User $user, SupervisedChatMessage $message): bool
    {
        return $user->isModerator() || $user->isAdmin();
    }

    public function update(User $user, SupervisedChatMessage $message): bool
    {
        return false;
    }

    public function delete(User $user, SupervisedChatMessage $message): bool
    {
        return false;
    }
}
