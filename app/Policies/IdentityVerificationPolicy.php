<?php

namespace App\Policies;

use App\Models\IdentityVerification;
use App\Models\User;

class IdentityVerificationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isModerator() || $user->isAdmin();
    }

    public function view(User $user, IdentityVerification $verification): bool
    {
        if ($user->isModerator() || $user->isAdmin()) {
            return true;
        }

        return $verification->user_id === $user->id;
    }

    /**
     * Strictly restricts decrypted National ID PII and provider payloads to moderators and admins.
     */
    public function viewSensitiveData(User $user, IdentityVerification $verification): bool
    {
        return $user->isModerator() || $user->isAdmin();
    }

    public function approve(User $user, IdentityVerification $verification): bool
    {
        if (! $user->isModerator() && ! $user->isAdmin()) {
            return false;
        }

        return $verification->user_id !== $user->id;
    }

    public function reject(User $user, IdentityVerification $verification): bool
    {
        if (! $user->isModerator() && ! $user->isAdmin()) {
            return false;
        }

        return $verification->user_id !== $user->id;
    }

    public function update(User $user, IdentityVerification $verification): bool
    {
        return false;
    }

    public function delete(User $user, IdentityVerification $verification): bool
    {
        return false;
    }
}
