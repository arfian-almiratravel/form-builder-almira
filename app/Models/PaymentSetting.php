<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property array<int, array<string, mixed>>|null $accounts
 * @property string|null $guide
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $updater
 */
class PaymentSetting extends Model
{
    public const MAX_ACCOUNTS = 30;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'accounts',
        'guide',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'accounts' => 'array',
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
     * Daftar rekening yang aman ditampilkan ke halaman publik.
     *
     * @return list<array{bank: string, branch: string|null, currency: string|null, account_number: string, account_holder: string}>
     */
    public function accountList(): array
    {
        $raw = $this->getAttribute('accounts');
        $accounts = [];

        if (! is_array($raw)) {
            return $accounts;
        }

        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }

            $bank = $this->stringValue($item['bank'] ?? null);
            $accountNumber = $this->stringValue($item['account_number'] ?? null);
            $holder = $this->stringValue($item['account_holder'] ?? null);

            if ($bank === null || $accountNumber === null || $holder === null) {
                continue;
            }

            $accounts[] = [
                'bank' => $bank,
                'branch' => $this->stringValue($item['branch'] ?? null),
                'currency' => $this->stringValue($item['currency'] ?? null),
                'account_number' => $accountNumber,
                'account_holder' => $holder,
            ];
        }

        return $accounts;
    }

    public function guideText(): ?string
    {
        $guide = $this->getAttribute('guide');

        if (! is_string($guide)) {
            return null;
        }

        $trimmed = trim($guide);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @return array{accounts: list<array{bank: string, branch: string|null, currency: string|null, account_number: string, account_holder: string}>, guide: string|null}
     */
    public function publicPayload(): array
    {
        return [
            'accounts' => $this->accountList(),
            'guide' => $this->guideText(),
        ];
    }

    private function stringValue(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
