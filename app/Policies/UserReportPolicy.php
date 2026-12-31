<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserReport;

class UserReportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isModerator() || $user->isAdmin();
    }

    public function view(User $user, UserReport $report): bool
    {
        return $user->isModerator() || $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return ! $user->isBanned() && ! $user->isSuspended();
    }

    public function update(User $user, UserReport $report): bool
    {
        return $user->isModerator() || $user->isAdmin();
    }

    public function delete(User $user, UserReport $report): bool
    {
        return false;
    }
}
