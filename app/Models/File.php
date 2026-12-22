<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $form_version_id
 * @property string $field_id
 * @property int|null $uploaded_by
 * @property string|null $guest_token
 * @property int|null $submission_id
 * @property string $original_name
 * @property string $disk
 * @property string $path
 * @property string $mime_type
 * @property int $size_bytes
 * @property string|null $checksum_sha256
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read FormVersion $formVersion
 * @property-read User|null $uploader
 * @property-read Submission|null $submission
 */
class File extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'form_version_id',
        'field_id',
        'uploaded_by',
        'guest_token',
        'submission_id',
        'original_name',
        'disk',
        'path',
        'mime_type',
        'size_bytes',
        'checksum_sha256',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'form_version_id' => 'integer',
            'uploaded_by' => 'integer',
            'submission_id' => 'integer',
            'size_bytes' => 'integer',
        ];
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
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * @return BelongsTo<Submission, $this>
     */
    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    public function previewUrl(): string
    {
        return '/files/'.$this->id;
    }

    public function downloadUrl(): string
    {
        return '/files/'.$this->id.'/download';
    }
}
