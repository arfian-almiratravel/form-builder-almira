<?php

namespace App\Policies;

use App\Models\File;
use App\Models\Submission;
use App\Models\User;

final class FilePolicy
{
    /**
     * Draft files (submission_id null) are visible only to their uploader.
     * Submission files are visible to all active authenticated users while
     * the submission is active; when soft deleted, only Admin may access.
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
            return $user->isAdmin();
        }

        if ($submission->trashed()) {
            return $user->isAdmin();
        }

        return true;
    }

    public function download(User $user, File $file): bool
    {
        return $this->view($user, $file);
    }
}
