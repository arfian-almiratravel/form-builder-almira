<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $submission_import_id
 * @property int $row_number
 * @property array<int, mixed> $errors
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read SubmissionImport $import
 */
class SubmissionImportError extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'submission_import_id',
        'row_number',
        'errors',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'submission_import_id' => 'integer',
            'row_number' => 'integer',
            'errors' => 'array',
        ];
    }

    /**
     * @return BelongsTo<SubmissionImport, $this>
     */
    public function import(): BelongsTo
    {
        return $this->belongsTo(SubmissionImport::class, 'submission_import_id');
    }
}
