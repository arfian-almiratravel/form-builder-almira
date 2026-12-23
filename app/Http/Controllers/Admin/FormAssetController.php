<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UploadFormAssetRequest;
use App\Models\Form;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\FormAssetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class FormAssetController extends Controller
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function store(
        UploadFormAssetRequest $request,
        Form $form,
        FormAssetService $assetService,
    ): JsonResponse {
        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages([
                'file' => ['File wajib diunggah.'],
            ]);
        }

        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        $asset = $assetService->store($form, $user, $file);

        $this->activityLogger->log($user, 'form_asset_uploaded', $form, [
            'form_id' => $form->id,
            'asset_id' => $asset->id,
            'mime_type' => $asset->mime_type,
            'size_bytes' => $asset->size_bytes,
        ], $request->ip());

        return response()->json([
            'data' => [
                'asset' => $assetService->payload($asset),
            ],
        ], 201);
    }
}
