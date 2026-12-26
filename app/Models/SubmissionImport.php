<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $form_id
 * @property int $form_version_id
 * @property int|null $created_by
 * @property string $original_name
 * @property string $disk
 * @property string $file_path
 * @property int $file_size
 * @property string $file_extension
 * @property string $source_mode
 * @property array<int, mixed>|null $source_columns
 * @property string $status
 * @property array<string, mixed>|null $mapping
 * @property int $total_rows
 * @property int $processed_rows
 * @property int $imported_rows
 * @property int $skipped_rows
 * @property int $failed_rows
 * @property string|null $error_message
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Form|null $form
 * @property-read FormVersion|null $formVersion
 * @property-read User|null $creator
 * @property-read Collection<int, SubmissionImportError> $errors
 * @property-read Collection<int, Submission> $submissions
 */
class SubmissionImport extends Model
{
    public const STATUS_UPLOADED = 'uploaded';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_COMPLETED_WITH_ERRORS = 'completed_with_errors';

    public const STATUS_FAILED = 'failed';

    public const SOURCE_COLUMNS = 'columns';

    public const SOURCE_PAIRS = 'pairs';

    public const TARGET_IGNORE = '__ignore';

    public const TARGET_OLD_ID = '__old_id';

    public const TARGET_SUBMITTED_AT = '__submitted_at';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'form_id',
        'form_version_id',
        'created_by',
        'original_name',
        'disk',
        'file_path',
        'file_size',
        'file_extension',
        'source_mode',
        'source_columns',
        'status',
        'mapping',
        'total_rows',
        'processed_rows',
        'imported_rows',
        'skipped_rows',
        'failed_rows',
        'error_message',
        'started_at',
        'finished_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'form_id' => 'integer',
            'form_version_id' => 'integer',
            'created_by' => 'integer',
            'file_size' => 'integer',
            'source_columns' => 'array',
            'mapping' => 'array',
            'total_rows' => 'integer',
            'processed_rows' => 'integer',
            'imported_rows' => 'integer',
            'skipped_rows' => 'integer',
            'failed_rows' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Form, $this>
     */
    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    /**
     * @return BelongsTo<FormVersion, $this>
     */
    public function formVersion(): BelongsTo
    {
        return $this->belongsTo(FormVersion::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<SubmissionImportError, $this>
     */
    public function errors(): HasMany
    {
        return $this->hasMany(SubmissionImportError::class)->orderBy('row_number')->orderBy('id');
    }

    /**
     * @return HasMany<Submission, $this>
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class)->orderBy('id');
    }

    public function isProcessed(): bool
    {
        return ! in_array($this->status, [self::STATUS_UPLOADED, self::STATUS_QUEUED, self::STATUS_PROCESSING], true);
    }
}
