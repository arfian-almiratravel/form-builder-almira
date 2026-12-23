<?php

namespace App\Policies;

use App\Models\Submission;
use App\Models\User;
use App\Support\PermissionCatalog;

final class SubmissionPolicy
{
    public function view(User $user, Submission $submission): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($submission->trashed()) {
            return $user->hasPermission(PermissionCatalog::SUBMISSIONS_DELETE);
        }

        return $user->hasPermission(PermissionCatalog::SUBMISSIONS_VIEW)
            || $user->hasPermission(PermissionCatalog::SUBMISSIONS_DELETE);
    }

    public function update(User $user, Submission $submission): bool
    {
        return $user->hasPermission(PermissionCatalog::SUBMISSIONS_EDIT);
    }

    public function delete(User $user, Submission $submission): bool
    {
        return $user->hasPermission(PermissionCatalog::SUBMISSIONS_DELETE);
    }

    public function restore(User $user, Submission $submission): bool
    {
        return $user->hasPermission(PermissionCatalog::SUBMISSIONS_DELETE);
    }

    public function export(User $user, ?Submission $submission = null): bool
    {
        return $user->hasPermission(PermissionCatalog::SUBMISSIONS_EXPORT);
    }
}
