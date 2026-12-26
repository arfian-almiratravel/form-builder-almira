<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateTelegramBotRequest;
use App\Models\TelegramBotSetting;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\TelegramApiClient;
use App\Services\TelegramApiException;
use App\Support\Iso8601;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TelegramBotController extends Controller
{
    public function edit(): Response
    {
        $setting = TelegramBotSetting::current();

        return Inertia::render('admin/integrations/telegram', [
            'telegramBot' => [
                'token_configured' => $setting->hasToken(),
                'token_hint' => $setting->tokenHint(),
                'bot_username' => $setting->bot_username,
                'bot_name' => $setting->bot_name,
                'updated_at' => Iso8601::utc($setting->updated_at),
            ],
        ]);
    }

    public function update(
        UpdateTelegramBotRequest $request,
        TelegramApiClient $api,
        ActivityLogger $activityLogger,
    ): RedirectResponse {
        $validated = $request->validated();
        $token = (string) $validated['bot_token'];

        try {
            $bot = $api->getMe($token);
        } catch (TelegramApiException $exception) {
            throw ValidationException::withMessages([
                'bot_token' => [$exception->getMessage()],
            ]);
        }

        $setting = TelegramBotSetting::current();
        $actor = $request->user();

        $setting->bot_token = $token;
        $setting->bot_username = $bot['username'];
        $setting->bot_name = $bot['name'];
        $setting->updated_by = $actor instanceof User ? $actor->id : null;
        $setting->save();

        if ($actor instanceof User) {
            $activityLogger->log($actor, 'telegram_bot_updated', $setting, [
                'bot_username' => $bot['username'],
                'bot_name' => $bot['name'],
            ], $request->ip());
        }

        return redirect()
            ->route('admin.integrations.telegram.edit')
            ->with('success', 'Token bot Telegram disimpan.');
    }
}
