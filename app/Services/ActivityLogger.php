<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

final class ActivityLogger
{
    /**
     * Record an audit entry. Metadata must only contain safe identifiers/counts;
     * never answers, file names, emails, or other PII.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function log(
        ?User $user,
        string $action,
        ?Model $subject = null,
        array $metadata = [],
        ?string $ipAddress = null,
    ): ActivityLog {
        return ActivityLog::query()->create([
            'user_id' => $user?->id,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject !== null ? (int) $subject->getKey() : null,
            'metadata' => $metadata === [] ? null : $metadata,
            'ip_address' => $ipAddress,
            'created_at' => Carbon::now('UTC'),
        ]);
    }
}
