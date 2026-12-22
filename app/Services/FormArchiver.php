<?php

namespace App\Services;

use App\Enums\FormStatus;
use App\Models\Form;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class FormArchiver
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly GoogleSheetSyncDispatcher $sheetSyncDispatcher,
    ) {}

    public function archive(Form $form, User $actor, ?string $ipAddress = null): Form
    {
        $archived = DB::transaction(function () use ($form, $actor, $ipAddress): Form {
            /** @var Form $lockedForm */
            $lockedForm = Form::query()->whereKey($form->id)->lockForUpdate()->firstOrFail();

            if ($lockedForm->status === FormStatus::Archived) {
                return $lockedForm;
            }

            $lockedForm->status = FormStatus::Archived;
            $lockedForm->save();

            $this->activityLogger->log(
                $actor,
                'form_archived',
                $lockedForm,
                ['form_id' => $lockedForm->id],
                $ipAddress,
            );

            return $lockedForm;
        });

        $this->sheetSyncDispatcher->dispatchHeader($archived->id);

        return $archived;
    }
}
