<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string|null $bot_token
 * @property string|null $bot_username
 * @property string|null $bot_name
 * @property bool $is_active
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $updater
 */
class TelegramBotSetting extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'bot_token',
        'bot_username',
        'bot_name',
        'is_active',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bot_token' => 'encrypted',
            'is_active' => 'boolean',
            'updated_by' => 'integer',
        ];
    }

    public static function current(): self
    {
        /** @var self|null $setting */
        $setting = self::query()->orderBy('id')->first();

        return $setting ?? new self;
    }

    public function hasToken(): bool
    {
        return is_string($this->bot_token) && trim($this->bot_token) !== '';
    }

    public function isEnabled(): bool
    {
        return $this->exists && $this->is_active === true;
    }

    public function canSend(): bool
    {
        return $this->hasToken() && $this->isEnabled();
    }

    public function tokenHint(): ?string
    {
        if (! $this->hasToken()) {
            return null;
        }

        $token = (string) $this->bot_token;
        $suffix = substr($token, -4);

        return '••••••'.$suffix;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
