<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateFormGoogleTagManagerRequest;
use App\Models\Form;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class FormGoogleTagManagerController extends Controller
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function edit(Form $form): Response
    {
        return Inertia::render('admin/forms/google-tag-manager', [
            'form' => [
                'id' => $form->id,
                'slug' => $form->slug,
                'name' => $form->name,
                'status' => $form->status->value,
            ],
            'gtm' => [
                'enabled' => (bool) $form->gtm_enabled,
                'container_id' => $form->gtm_container_id,
            ],
        ]);
    }

    public function update(UpdateFormGoogleTagManagerRequest $request, Form $form): RedirectResponse
    {
        $validated = $request->validated();
        $enabled = (bool) $validated['enabled'];
        $containerId = $validated['container_id'] ?? null;
        $normalizedContainerId = is_string($containerId) && $containerId !== '' ? $containerId : null;

        $form->gtm_enabled = $enabled;
        $form->gtm_container_id = $normalizedContainerId;
        $form->save();

        $actor = $request->user();

        if ($actor instanceof User) {
            $this->activityLogger->log($actor, 'form_gtm_updated', $form, [
                'form_id' => $form->id,
                'gtm_enabled' => $enabled,
                'gtm_container_id' => $normalizedContainerId,
            ], $request->ip());
        }

        return redirect()
            ->route('admin.forms.google-tag-manager.edit', $form)
            ->with(
                'success',
                $enabled
                    ? 'Integrasi Google Tag Manager diaktifkan.'
                    : 'Integrasi Google Tag Manager disimpan (nonaktif).',
            );
    }
}
