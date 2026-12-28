<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DeleteTelegramBotRequest;
use App\Http\Requests\Admin\UpdateTelegramBotRequest;
use App\Http\Requests\Admin\UpdateTelegramBotStatusRequest;
use App\Models\Form;
use App\Models\TelegramBotSetting;
use App\Models\TelegramNotificationLog;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\TelegramApiClient;
use App\Services\TelegramApiException;
use App\Support\Iso8601;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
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
                'active' => $setting->canSend(),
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
        $isNew = ! $setting->exists;
        $actor = $request->user();

        $setting->bot_token = $token;
        $setting->bot_username = $bot['username'];
        $setting->bot_name = $bot['name'];

        if ($isNew) {
            $setting->is_active = true;
        }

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

    public function updateStatus(
        UpdateTelegramBotStatusRequest $request,
        ActivityLogger $activityLogger,
    ): RedirectResponse {
        $validated = $request->validated();
        $active = (bool) $validated['active'];
        $actor = $request->user();

        $result = DB::transaction(function () use ($active, $actor, $request, $activityLogger): string {
            /** @var TelegramBotSetting|null $setting */
            $setting = TelegramBotSetting::query()->orderBy('id')->lockForUpdate()->first();

            if ($setting === null || ! $setting->hasToken()) {
                throw ValidationException::withMessages([
                    'active' => ['Bot Telegram belum dikonfigurasi.'],
                ]);
            }

            if ($setting->isEnabled() === $active) {
                return 'unchanged';
            }

            $setting->is_active = $active;

            if ($actor instanceof User) {
                $setting->updated_by = $actor->id;
            }

            $setting->save();

            if (! $active) {
                TelegramNotificationLog::query()
                    ->whereIn('status', [
                        TelegramNotificationLog::STATUS_PENDING,
                        TelegramNotificationLog::STATUS_FAILED,
                    ])
                    ->update([
                        'status' => TelegramNotificationLog::STATUS_CANCELLED,
                        'error_message' => 'Bot Telegram dinonaktifkan.',
                    ]);
            }

            $activityLogger->log(
                $actor instanceof User ? $actor : null,
                'telegram_bot_status_updated',
                $setting,
                [
                    'active' => $active,
                    'bot_username' => $setting->bot_username,
                ],
                $request->ip(),
            );

            return 'updated';
        });

        if ($result === 'unchanged') {
            return redirect()
                ->route('admin.integrations.telegram.edit')
                ->with('info', $active ? 'Bot Telegram sudah aktif.' : 'Bot Telegram sudah nonaktif.');
        }

        return redirect()
            ->route('admin.integrations.telegram.edit')
            ->with('success', $active ? 'Bot Telegram diaktifkan.' : 'Bot Telegram dinonaktifkan.');
    }

    public function destroy(
        DeleteTelegramBotRequest $request,
        ActivityLogger $activityLogger,
    ): RedirectResponse {
        $validated = $request->validated();
        $actor = $request->user() instanceof User ? $request->user() : null;

        DB::transaction(function () use ($validated, $actor, $request, $activityLogger): void {
            /** @var TelegramBotSetting|null $setting */
            $setting = TelegramBotSetting::query()->orderBy('id')->lockForUpdate()->first();

            if ($setting === null || ! $setting->hasToken()) {
                throw ValidationException::withMessages([
                    'confirmation_name' => ['Belum ada bot Telegram yang dikonfigurasi.'],
                ]);
            }

            $target = is_string($setting->bot_username) && trim($setting->bot_username) !== ''
                ? trim($setting->bot_username)
                : (is_string($setting->bot_name) && trim($setting->bot_name) !== ''
                    ? trim($setting->bot_name)
                    : 'HAPUS');
            $typed = ltrim(trim((string) $validated['confirmation_name']), '@');

            if ($typed === '' || strcasecmp($typed, $target) !== 0) {
                throw ValidationException::withMessages([
                    'confirmation_name' => ['Nama bot yang diketik tidak sesuai.'],
                ]);
            }

            $disabledFormsCount = Form::query()
                ->where('telegram_enabled', true)
                ->update(['telegram_enabled' => false]);

            TelegramNotificationLog::query()
                ->whereIn('status', [
                    TelegramNotificationLog::STATUS_PENDING,
                    TelegramNotificationLog::STATUS_FAILED,
                ])
                ->update([
                    'status' => TelegramNotificationLog::STATUS_CANCELLED,
                    'error_message' => 'Bot Telegram dihapus.',
                ]);

            $metadata = [
                'bot_username' => $setting->bot_username,
                'bot_name' => $setting->bot_name,
                'disabled_forms_count' => $disabledFormsCount,
            ];

            $setting->delete();

            $activityLogger->log(
                $actor,
                'telegram_bot_deleted',
                $setting,
                $metadata,
                $request->ip(),
            );
        });

        return redirect()
            ->route('admin.integrations.telegram.edit')
            ->with('success', 'Bot Telegram dihapus.');
    }
}
