<?php

namespace App\Http\Controllers;

use App\Enums\RegionLevel;
use App\Http\Requests\RegionIndexRequest;
use App\Services\RegionService;
use Illuminate\Http\JsonResponse;

class RegionController extends Controller
{
    public function index(RegionIndexRequest $request, RegionService $regions): JsonResponse
    {
        $level = RegionLevel::tryFrom((string) $request->route('level'));

        if ($level === null) {
            abort(404);
        }

        $validated = $request->validated();
        $parentCode = null;
        $search = null;
        $limit = 50;

        if (array_key_exists('parent_code', $validated) && is_string($validated['parent_code'])) {
            $parentCode = $validated['parent_code'];
        }

        if (array_key_exists('search', $validated) && is_string($validated['search'])) {
            $search = $validated['search'];
        }

        if (array_key_exists('limit', $validated) && is_numeric($validated['limit'])) {
            $limit = (int) $validated['limit'];
        }

        return response()->json([
            'data' => $regions->list($level, $parentCode, $search, $limit),
        ]);
    }
}
