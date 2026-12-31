<?php

namespace App\Policies;

use App\Models\PermanentBan;
use App\Models\User;

class PermanentBanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isModerator() || $user->isAdmin();
    }

    public function view(User $user, PermanentBan $ban): bool
    {
        return $user->isModerator() || $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isModerator() || $user->isAdmin();
    }

    public function update(User $user, PermanentBan $ban): bool
    {
        return false;
    }

    public function delete(User $user, PermanentBan $ban): bool
    {
        return false;
    }
}
