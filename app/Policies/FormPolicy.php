<?php

namespace App\Policies;

use App\Enums\FormStatus;
use App\Models\Form;
use App\Models\User;

final class FormPolicy
{
    /**
     * Whether the user may fill/save draft/submit the form: only published
     * forms are open for filling (controllers surface this as 404).
     */
    public function fill(User $user, Form $form): bool
    {
        return $user->is_active && $form->status === FormStatus::Published;
    }
}
