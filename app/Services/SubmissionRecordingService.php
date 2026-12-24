<?php

namespace App\Services;

use App\Models\Submission;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class SubmissionRecordingService
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    /**
     * Ubah status pencatatan submission (global, bukan per-user).
     *
     * @throws ModelNotFoundException
     */
    public function setRecorded(
        Submission $submission,
        bool $recorded,
        User $actor,
        ?string $ipAddress = null,
    ): Submission {
        $updated = DB::transaction(function () use ($submission, $recorded, $actor, $ipAddress): Submission {
            /** @var Submission $locked */
            $locked = Submission::withTrashed()
                ->whereKey($submission->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $wasRecorded = $locked->recorded_at !== null;

            if ($recorded === $wasRecorded) {
                return $locked;
            }

            if ($recorded) {
                $locked->recorded_at = Carbon::now('UTC');
                $locked->recorded_by = $actor->id;
            } else {
                $locked->recorded_at = null;
                $locked->recorded_by = null;
            }

            $locked->save();

            $this->activityLogger->log(
                $actor,
                $recorded ? 'submission_recorded' : 'submission_unrecorded',
                $locked,
                [
                    'form_id' => $locked->form_id,
                    'submission_id' => $locked->id,
                ],
                $ipAddress,
            );

            return $locked->refresh();
        });

        return $updated;
    }

    /**
     * Jumlah submission aktif yang belum dicatat (global) untuk badge menu.
     */
    public function unrecordedCountFor(User $user): int
    {
        if (! $user->is_active || ! $user->hasAnyPermission([
            PermissionCatalog::SUBMISSIONS_VIEW,
            PermissionCatalog::SUBMISSIONS_DELETE,
        ])) {
            return 0;
        }

        return Submission::query()->whereNull('recorded_at')->count();
    }
}
