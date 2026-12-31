<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WaliVerification;

class WaliVerificationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isModerator() || $user->isAdmin();
    }

    public function viewSensitiveData(User $user, WaliVerification $verification): bool
    {
        return $user->isModerator() || $user->isAdmin();
    }

    public function recordVideoCall(User $user, WaliVerification $verification): bool
    {
        if (! $user->isModerator() && ! $user->isAdmin()) {
            return false;
        }

        return $verification->user_id !== $user->id;
    }

    public function approve(User $user, WaliVerification $verification): bool
    {
        if (! $user->isModerator() && ! $user->isAdmin()) {
            return false;
        }

        return $verification->user_id !== $user->id;
    }

    public function reject(User $user, WaliVerification $verification): bool
    {
        if (! $user->isModerator() && ! $user->isAdmin()) {
            return false;
        }

        return $verification->user_id !== $user->id;
    }
}
