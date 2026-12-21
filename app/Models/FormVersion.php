<?php

namespace App\Models;

use App\Enums\FormVersionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $form_id
 * @property int $version_no
 * @property int|null $revision_no
 * @property FormVersionStatus $status
 * @property array<string, mixed> $schema
 * @property Carbon|null $published_at
 * @property int|null $published_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Form $form
 * @property-read User|null $publisher
 */
class FormVersion extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'form_id',
        'version_no',
        'revision_no',
        'status',
        'schema',
        'published_at',
        'published_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'form_id' => 'integer',
            'version_no' => 'integer',
            'revision_no' => 'integer',
            'status' => FormVersionStatus::class,
            'schema' => 'array',
            'published_at' => 'datetime',
            'published_by' => 'integer',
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
     * @return BelongsTo<User, $this>
     */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
