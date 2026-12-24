<?php

namespace App\Services;

use App\Models\Submission;
use App\Models\SubmissionRead;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class SubmissionReadService
{
    public function canReceiveNewMarkers(User $user): bool
    {
        return $user->is_active && $user->hasAnyPermission([
            PermissionCatalog::SUBMISSIONS_VIEW,
            PermissionCatalog::SUBMISSIONS_DELETE,
        ]);
    }

    public function markRead(Submission $submission, User $user): void
    {
        $now = Carbon::now('UTC');

        DB::table('submission_reads')->insertOrIgnore([
            'submission_id' => $submission->id,
            'user_id' => $user->id,
            'read_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * Dipakai saat submission dipulihkan agar tidak muncul kembali sebagai
     * data baru untuk pengguna mana pun.
     */
    public function markReadForAllUsers(Submission $submission): void
    {
        $now = Carbon::now('UTC');
        $userIds = DB::table('users')->orderBy('id')->pluck('id')->all();

        foreach (array_chunk($userIds, 500) as $chunk) {
            $rows = [];

            foreach ($chunk as $userId) {
                $rows[] = [
                    'submission_id' => $submission->id,
                    'user_id' => (int) $userId,
                    'read_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DB::table('submission_reads')->insertOrIgnore($rows);
        }
    }

    /**
     * ID submission pada daftar yang masih ditandai baru untuk pengguna.
     *
     * @param  array<int, Submission>  $submissions
     * @return list<int>
     */
    public function newSubmissionIds(User $user, array $submissions): array
    {
        if (! $this->canReceiveNewMarkers($user) || $user->submissions_new_since === null || $submissions === []) {
            return [];
        }

        $since = $user->submissions_new_since;
        $candidates = [];

        foreach ($submissions as $submission) {
            if ($submission->trashed()) {
                continue;
            }

            if ($submission->submitted_at->lt($since)) {
                continue;
            }

            if ($submission->created_by !== null && $submission->created_by === $user->id) {
                continue;
            }

            $candidates[] = $submission->id;
        }

        if ($candidates === []) {
            return [];
        }

        $readIds = SubmissionRead::query()
            ->where('user_id', $user->id)
            ->whereIn('submission_id', $candidates)
            ->pluck('submission_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        return array_values(array_diff($candidates, $readIds));
    }

    public function unreadCountFor(User $user): int
    {
        if (! $this->canReceiveNewMarkers($user) || $user->submissions_new_since === null) {
            return 0;
        }

        return Submission::query()
            ->where('submitted_at', '>=', $user->submissions_new_since)
            ->where(function ($query) use ($user): void {
                $query
                    ->whereNull('created_by')
                    ->orWhere('created_by', '!=', $user->id);
            })
            ->whereDoesntHave('reads', function ($query) use ($user): void {
                $query->where('user_id', $user->id);
            })
            ->count();
    }
}
