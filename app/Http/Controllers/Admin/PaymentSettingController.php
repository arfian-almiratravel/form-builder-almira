<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdatePaymentSettingsRequest;
use App\Models\PaymentSetting;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\Iso8601;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PaymentSettingController extends Controller
{
    public function edit(): Response
    {
        $setting = PaymentSetting::current();

        return Inertia::render('admin/settings/payment', [
            'paymentInfo' => [
                'accounts' => $setting->accountList(),
                'guide' => $setting->guideText() ?? '',
                'updated_at' => Iso8601::utc($setting->updated_at),
            ],
        ]);
    }

    public function update(
        UpdatePaymentSettingsRequest $request,
        ActivityLogger $activityLogger,
    ): RedirectResponse {
        $validated = $request->validated();
        $setting = PaymentSetting::current();
        $actor = $request->user() instanceof User ? $request->user() : null;

        $rawAccounts = is_array($validated['accounts'] ?? null) ? $validated['accounts'] : [];
        $accounts = [];

        foreach ($rawAccounts as $account) {
            if (! is_array($account)) {
                continue;
            }

            $accounts[] = [
                'bank' => (string) $account['bank'],
                'branch' => is_string($account['branch'] ?? null) && trim($account['branch']) !== ''
                    ? trim($account['branch'])
                    : null,
                'currency' => is_string($account['currency'] ?? null) && trim($account['currency']) !== ''
                    ? strtoupper(trim($account['currency']))
                    : null,
                'account_number' => (string) $account['account_number'],
                'account_holder' => (string) $account['account_holder'],
            ];
        }

        $guide = is_string($validated['guide'] ?? null) && trim($validated['guide']) !== ''
            ? trim($validated['guide'])
            : null;

        $setting->accounts = $accounts;
        $setting->guide = $guide;

        if ($actor !== null) {
            $setting->updated_by = $actor->id;
        }

        $setting->save();

        $activityLogger->log($actor, 'payment_settings_updated', $setting, [
            'accounts_count' => count($accounts),
            'has_guide' => $guide !== null,
        ], $request->ip());

        return redirect()
            ->route('admin.settings.payment.edit')
            ->with('success', 'Informasi pembayaran disimpan.');
    }
}
