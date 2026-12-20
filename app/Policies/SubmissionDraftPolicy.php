<?php

namespace App\Policies;

use App\Models\SubmissionDraft;
use App\Models\User;

final class SubmissionDraftPolicy
{
    public function view(User $user, SubmissionDraft $draft): bool
    {
        return $user->is_active && $draft->user_id === $user->id;
    }

    public function update(User $user, SubmissionDraft $draft): bool
    {
        return $user->is_active && $draft->user_id === $user->id;
    }
}
