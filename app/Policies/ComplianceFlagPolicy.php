<?php

namespace App\Policies;

use App\Models\ComplianceFlag;
use App\Models\User;

class ComplianceFlagPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isModerator() || $user->isAdmin();
    }

    public function view(User $user, ComplianceFlag $flag): bool
    {
        return $user->isModerator() || $user->isAdmin();
    }
}
