<?php

namespace App\Http\Controllers;

use App\Enums\FormStatus;
use App\Models\FormAsset;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class FormAssetShowController extends Controller
{
    public function show(Request $request, FormAsset $formAsset): Response
    {
        if ($request->user() === null && $formAsset->form->status !== FormStatus::Published) {
            abort(404);
        }

        $disk = Storage::disk($formAsset->disk);

        if (! $disk->exists($formAsset->path)) {
            abort(404);
        }

        $content = $disk->get($formAsset->path);

        if (! is_string($content)) {
            abort(404);
        }

        return response($content, 200, [
            'Content-Type' => $formAsset->mime_type,
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
