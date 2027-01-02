<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSocialMediaSettingsRequest;
use App\Models\SocialMediaSetting;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\Iso8601;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SocialMediaSettingController extends Controller
{
    public function edit(): Response
    {
        $setting = SocialMediaSetting::current();

        return Inertia::render('admin/settings/social-media', [
            'socialMedia' => [
                ...$setting->urls(),
                'updated_at' => Iso8601::utc($setting->updated_at),
            ],
        ]);
    }

    public function update(
        UpdateSocialMediaSettingsRequest $request,
        ActivityLogger $activityLogger,
    ): RedirectResponse {
        $validated = $request->validated();
        $setting = SocialMediaSetting::current();
        $actor = $request->user() instanceof User ? $request->user() : null;

        foreach (SocialMediaSetting::urlFields() as $field) {
            $value = $validated[$field] ?? null;
            $setting->setAttribute($field, is_string($value) && trim($value) !== '' ? trim($value) : null);
        }

        if ($actor !== null) {
            $setting->updated_by = $actor->id;
        }

        $setting->save();

        $platforms = $setting->configuredPlatforms();

        $activityLogger->log($actor, 'social_media_updated', $setting, [
            'configured_platforms' => $platforms,
            'configured_count' => count($platforms),
        ], $request->ip());

        return redirect()
            ->route('admin.settings.social-media.edit')
            ->with('success', 'Tautan sosial media disimpan.');
    }
}
