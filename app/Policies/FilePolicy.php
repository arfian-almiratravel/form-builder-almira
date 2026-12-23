<?php

namespace App\Policies;

use App\Models\File;
use App\Models\Submission;
use App\Models\User;
use App\Support\PermissionCatalog;

final class FilePolicy
{
    /**
     * Draft files (submission_id null) are visible only to their uploader.
     * Submission files are visible to users with submission view permission
     * while active; trashed submission files require delete/trash permission.
     */
    public function view(User $user, File $file): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($file->submission_id === null) {
            return $file->uploaded_by === $user->id;
        }

        $submission = Submission::withTrashed()->find($file->submission_id);

        if ($submission === null) {
            return $user->hasPermission(PermissionCatalog::SUBMISSIONS_DELETE);
        }

        if ($submission->trashed()) {
            return $user->hasPermission(PermissionCatalog::SUBMISSIONS_DELETE);
        }

        return $user->hasPermission(PermissionCatalog::SUBMISSIONS_VIEW)
            || $user->hasPermission(PermissionCatalog::SUBMISSIONS_DELETE);
    }

    public function download(User $user, File $file): bool
    {
        return $this->view($user, $file);
    }
}
