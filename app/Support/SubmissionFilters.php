<?php

namespace App\Support;

use App\Models\Submission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Normalized submission list/export filters shared by index and export.
 */
final class SubmissionFilters
{
    public function __construct(
        public readonly ?int $formId,
        public readonly ?int $createdBy,
        public readonly ?string $dateFrom,
        public readonly ?string $dateTo,
        public readonly ?string $trashed,
    ) {}

    /**
     * Build filters from validated request input.
     *
     * @param  array<string, mixed>  $validated
     */
    public static function fromValidated(array $validated): self
    {
        $formId = $validated['form_id'] ?? null;
        $createdBy = $validated['created_by'] ?? null;
        $dateFrom = $validated['date_from'] ?? null;
        $dateTo = $validated['date_to'] ?? null;
        $trashed = $validated['trashed'] ?? null;

        return new self(
            $formId !== null && $formId !== '' ? (int) $formId : null,
            $createdBy !== null && $createdBy !== '' ? (int) $createdBy : null,
            is_string($dateFrom) && $dateFrom !== '' ? $dateFrom : null,
            is_string($dateTo) && $dateTo !== '' ? $dateTo : null,
            is_string($trashed) && $trashed !== '' ? $trashed : null,
        );
    }

    /**
     * Apply filters to a Submission query (docs/04-contracts.md §6).
     *
     * @param  Builder<Submission>  $query
     * @return Builder<Submission>
     */
    public function apply(Builder $query): Builder
    {
        if ($this->trashed === 'only') {
            $query->onlyTrashed();
        } elseif ($this->trashed === 'with') {
            $query->withTrashed();
        }

        if ($this->formId !== null) {
            $query->where('form_id', $this->formId);
        }

        if ($this->createdBy !== null) {
            $query->where('created_by', $this->createdBy);
        }

        if ($this->dateFrom !== null) {
            $query->where('submitted_at', '>=', $this->jakartaDayStartUtc($this->dateFrom));
        }

        if ($this->dateTo !== null) {
            $query->where('submitted_at', '<', $this->jakartaDayStartUtc($this->dateTo)->addDay());
        }

        return $query;
    }

    /**
     * Effective filters for summary/chart queries: when both date filters are
     * empty, default to the last N calendar days in Asia/Jakarta (inclusive).
     */
    public function withDefaultPeriodIfEmpty(int $days = 30, ?Carbon $now = null): self
    {
        if ($this->dateFrom !== null || $this->dateTo !== null) {
            return $this;
        }

        $today = ($now ?? Carbon::now('Asia/Jakarta'))
            ->copy()
            ->timezone('Asia/Jakarta')
            ->startOfDay();

        return new self(
            $this->formId,
            $this->createdBy,
            $today->copy()->subDays(max(1, $days) - 1)->toDateString(),
            $today->toDateString(),
            $this->trashed,
        );
    }

    /**
     * @return array{form_id: int|null, created_by: int|null, date_from: string|null, date_to: string|null, trashed: string|null}
     */
    public function toArray(): array
    {
        return [
            'form_id' => $this->formId,
            'created_by' => $this->createdBy,
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'trashed' => $this->trashed,
        ];
    }

    /**
     * Number of active filter parameters (used for safe export audit metadata).
     */
    public function count(): int
    {
        $active = 0;

        foreach ([$this->formId, $this->createdBy, $this->dateFrom, $this->dateTo, $this->trashed] as $value) {
            if ($value !== null) {
                $active++;
            }
        }

        return $active;
    }

    private function jakartaDayStartUtc(string $date): Carbon
    {
        return Carbon::createFromFormat('!Y-m-d', $date, 'Asia/Jakarta')->startOfDay()->utc();
    }
}
