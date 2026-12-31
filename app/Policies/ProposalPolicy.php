<?php

namespace App\Policies;

use App\Models\Proposal;
use App\Models\User;

class ProposalPolicy
{
    public function viewAny(User $user): bool
    {
        if ($user->isSeeker()) {
            return $user->isIdentityVerified();
        }

        return $user->role !== null;
    }

    public function view(User $user, Proposal $proposal): bool
    {
        if ($user->isModerator() || $user->isAdmin()) {
            return true;
        }

        if ($user->isSeeker() && $proposal->involvesSeeker($user)) {
            return true;
        }

        if ($proposal->isAssignedWali($user)) {
            return true;
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->isSeeker() && $user->isIdentityVerified();
    }

    public function update(User $user, Proposal $proposal): bool
    {
        return false;
    }

    public function delete(User $user, Proposal $proposal): bool
    {
        return false;
    }

    public function submitToWali(User $user, Proposal $proposal): bool
    {
        return $user->isSeeker() && $proposal->isRecipient($user);
    }

    public function approveWali(User $user, Proposal $proposal): bool
    {
        return $proposal->isAssignedWali($user);
    }

    public function advanceToFamilyMeeting(User $user, Proposal $proposal): bool
    {
        return $proposal->isAssignedWali($user);
    }

    public function confirmEngagement(User $user, Proposal $proposal): bool
    {
        return $proposal->isAssignedWali($user);
    }

    public function close(User $user, Proposal $proposal): bool
    {
        if ($user->isModerator() || $user->isAdmin()) {
            return true;
        }

        if ($user->isSeeker() && $proposal->involvesSeeker($user)) {
            return true;
        }

        if ($proposal->isAssignedWali($user)) {
            return true;
        }

        return false;
    }
}
