<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string|null $instagram_url
 * @property string|null $tiktok_url
 * @property string|null $facebook_url
 * @property string|null $youtube_url
 * @property string|null $linkedin_url
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $updater
 */
class SocialMediaSetting extends Model
{
    /**
     * Urutan platform yang ditampilkan di footer dan pengaturan Admin.
     *
     * @var array<string, array{label: string, field: string}>
     */
    public const PLATFORMS = [
        'instagram' => ['label' => 'Instagram', 'field' => 'instagram_url'],
        'tiktok' => ['label' => 'TikTok', 'field' => 'tiktok_url'],
        'facebook' => ['label' => 'Facebook', 'field' => 'facebook_url'],
        'youtube' => ['label' => 'YouTube', 'field' => 'youtube_url'],
        'linkedin' => ['label' => 'LinkedIn', 'field' => 'linkedin_url'],
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'instagram_url',
        'tiktok_url',
        'facebook_url',
        'youtube_url',
        'linkedin_url',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'updated_by' => 'integer',
        ];
    }

    public static function current(): self
    {
        /** @var self|null $setting */
        $setting = self::query()->orderBy('id')->first();

        return $setting ?? new self;
    }

    /**
     * @return list<string>
     */
    public static function urlFields(): array
    {
        return array_values(array_map(
            static fn (array $platform): string => $platform['field'],
            self::PLATFORMS,
        ));
    }

    /**
     * @return array<string, string|null>
     */
    public function urls(): array
    {
        $urls = [];

        foreach (self::PLATFORMS as $platform) {
            $value = $this->getAttribute($platform['field']);
            $urls[$platform['field']] = is_string($value) && trim($value) !== '' ? $value : null;
        }

        return $urls;
    }

    /**
     * Tautan aktif dalam urutan tampilan; platform tanpa URL tidak dikirim.
     *
     * @return list<array{platform: string, label: string, url: string}>
     */
    public function links(): array
    {
        $links = [];

        foreach (self::PLATFORMS as $key => $platform) {
            $value = $this->getAttribute($platform['field']);

            if (! is_string($value) || trim($value) === '') {
                continue;
            }

            $links[] = [
                'platform' => $key,
                'label' => $platform['label'],
                'url' => trim($value),
            ];
        }

        return $links;
    }

    /**
     * @return list<string>
     */
    public function configuredPlatforms(): array
    {
        $platforms = [];

        foreach (self::PLATFORMS as $key => $platform) {
            $value = $this->getAttribute($platform['field']);

            if (is_string($value) && trim($value) !== '') {
                $platforms[] = $key;
            }
        }

        return $platforms;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
