<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateFormMetaPixelRequest;
use App\Models\Form;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\MetaPixelService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class FormMetaPixelController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly MetaPixelService $metaPixel,
    ) {}

    public function edit(Form $form): Response
    {
        return Inertia::render('admin/forms/meta-pixel', [
            'form' => [
                'id' => $form->id,
                'slug' => $form->slug,
                'name' => $form->name,
                'status' => $form->status->value,
            ],
            'metaPixel' => [
                'enabled' => (bool) $form->meta_pixel_enabled,
                'pixel_id' => $form->meta_pixel_id,
                'submit_event' => $this->metaPixel->submitEvent($form),
            ],
        ]);
    }

    public function update(UpdateFormMetaPixelRequest $request, Form $form): RedirectResponse
    {
        $validated = $request->validated();
        $enabled = (bool) $validated['enabled'];
        $pixelId = $validated['pixel_id'] ?? null;
        $normalizedPixelId = is_string($pixelId) && $pixelId !== '' ? $pixelId : null;
        $submitEvent = isset($validated['submit_event']) && is_string($validated['submit_event']) && $validated['submit_event'] !== ''
            ? $this->metaPixel->normalizeSubmitEvent($validated['submit_event'])
            : $this->metaPixel->submitEvent($form);

        $form->meta_pixel_enabled = $enabled;
        $form->meta_pixel_id = $normalizedPixelId;
        $form->meta_pixel_submit_event = $submitEvent;
        $form->save();

        $actor = $request->user();

        if ($actor instanceof User) {
            $this->activityLogger->log($actor, 'form_meta_pixel_updated', $form, [
                'form_id' => $form->id,
                'meta_pixel_enabled' => $enabled,
                'meta_pixel_id' => $normalizedPixelId,
                'meta_pixel_submit_event' => $submitEvent,
            ], $request->ip());
        }

        return redirect()
            ->route('admin.forms.meta-pixel.edit', $form)
            ->with(
                'success',
                $enabled
                    ? 'Integrasi Meta Pixel diaktifkan.'
                    : 'Integrasi Meta Pixel disimpan (nonaktif).',
            );
    }
}
