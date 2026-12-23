<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $form_sheet_integration_id
 * @property int $submission_id
 * @property string $status
 * @property int $attempts
 * @property string|null $last_error
 * @property Carbon|null $last_attempt_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read FormSheetIntegration $integration
 * @property-read Submission|null $submission
 */
class FormSheetSyncLog extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_FAILED = 'failed';

    public const STATUS_DELETED = 'deleted';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'form_sheet_integration_id',
        'submission_id',
        'status',
        'attempts',
        'last_error',
        'last_attempt_at',
        'delivered_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'form_sheet_integration_id' => 'integer',
            'submission_id' => 'integer',
            'attempts' => 'integer',
            'last_attempt_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<FormSheetIntegration, $this>
     */
    public function integration(): BelongsTo
    {
        return $this->belongsTo(FormSheetIntegration::class, 'form_sheet_integration_id');
    }

    /**
     * @return BelongsTo<Submission, $this>
     */
    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class)->withTrashed();
    }
}
