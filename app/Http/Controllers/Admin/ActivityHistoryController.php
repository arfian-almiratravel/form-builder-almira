<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use App\Rules\DateYmd;
use App\Services\ActivityHistoryService;
use App\Support\PermissionCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ActivityHistoryController extends Controller
{
    public function __construct(private readonly ActivityHistoryService $history) {}

    public function index(Request $request): Response
    {
        Gate::authorize(PermissionCatalog::HISTORY_VIEW);

        $validated = $request->validate([
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'action' => ['nullable', 'string', 'max:100'],
            'subject_type' => ['nullable', 'string', Rule::in($this->history->subjectTypeValues())],
            'date_from' => ['nullable', 'string', new DateYmd],
            'date_to' => ['nullable', 'string', new DateYmd],
            'page' => ['nullable', 'integer', 'min:1'],
        ], [
            'user_id.integer' => 'Pengguna tidak valid.',
            'user_id.exists' => 'Pengguna tidak ditemukan.',
            'subject_type.in' => 'Jenis objek tidak valid.',
            'page.integer' => 'Halaman tidak valid.',
            'page.min' => 'Halaman minimal 1.',
        ]);

        $userId = $this->nullableInt($validated['user_id'] ?? null);
        $action = $this->nullableString($validated['action'] ?? null);
        $subjectType = $this->nullableString($validated['subject_type'] ?? null);
        $dateFrom = $this->nullableString($validated['date_from'] ?? null);
        $dateTo = $this->nullableString($validated['date_to'] ?? null);

        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            throw ValidationException::withMessages([
                'date_to' => ['Tanggal "Sampai" tidak boleh lebih awal dari tanggal "Dari".'],
            ]);
        }

        /** @var Builder<ActivityLog> $query */
        $query = ActivityLog::query()->with(['user:id,name']);

        if ($userId !== null) {
            $query->where('user_id', $userId);
        }

        if ($action !== null) {
            $query->where('action', $action);
        }

        if ($subjectType !== null) {
            $subjectClass = $this->history->subjectClassFor($subjectType);

            if ($subjectClass !== null) {
                $query->where('subject_type', $subjectClass);
            }
        }

        if ($dateFrom !== null) {
            $start = Carbon::createFromFormat('Y-m-d', $dateFrom, 'Asia/Jakarta')?->startOfDay()->utc();

            if ($start !== null) {
                $query->where('created_at', '>=', $start);
            }
        }

        if ($dateTo !== null) {
            $end = Carbon::createFromFormat('Y-m-d', $dateTo, 'Asia/Jakarta')?->endOfDay()->utc();

            if ($end !== null) {
                $query->where('created_at', '<=', $end);
            }
        }

        $paginator = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $viewer = $request->user();
        $activities = $this->history->presentMany($paginator->items(), $viewer instanceof User ? $viewer : null);

        return Inertia::render('admin/history/index', [
            'filters' => [
                'user_id' => $userId,
                'action' => $action,
                'subject_type' => $subjectType,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ],
            'userOptions' => User::query()
                ->orderBy('name')
                ->orderBy('id')
                ->get(['id', 'name'])
                ->map(static fn (User $user): array => [
                    'id' => $user->id,
                    'name' => $user->name,
                ])
                ->all(),
            'actionOptions' => $this->history->actionOptions(),
            'subjectTypeOptions' => $this->history->subjectTypeOptions(),
            'activities' => [
                'data' => $activities,
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
                'links' => [
                    'prev' => $paginator->previousPageUrl(),
                    'next' => $paginator->nextPageUrl(),
                ],
            ],
        ]);
    }

    private function nullableInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            return (int) $value;
        }

        return null;
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
