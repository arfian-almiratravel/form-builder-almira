<?php

namespace App\Policies;

use App\Models\Submission;
use App\Models\User;

final class SubmissionPolicy
{
    /**
     * All active authenticated users may view submissions; soft-deleted
     * submissions are visible to Admin only (controllers surface CS access as
     * 404 per docs/04-contracts.md §6).
     */
    public function view(User $user, Submission $submission): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return ! $submission->trashed() || $user->isAdmin();
    }

    /**
     * Editing is allowed for all active authenticated users on active
     * submissions; the trashed check is enforced in SubmissionRevisionService
     * with an explicit validation error.
     */
    public function update(User $user, Submission $submission): bool
    {
        return $user->is_active;
    }

    public function delete(User $user, Submission $submission): bool
    {
        return $user->is_active && $user->isAdmin();
    }

    public function restore(User $user, Submission $submission): bool
    {
        return $user->is_active && $user->isAdmin();
    }

    public function export(User $user, ?Submission $submission = null): bool
    {
        return $user->is_active;
    }
}
