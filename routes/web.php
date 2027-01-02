<?php

use App\Enums\RegionLevel;
use App\Http\Controllers\Admin\ActivityHistoryController;
use App\Http\Controllers\Admin\FormAssetController;
use App\Http\Controllers\Admin\FormCategoryController;
use App\Http\Controllers\Admin\FormController;
use App\Http\Controllers\Admin\FormGoogleSheetController;
use App\Http\Controllers\Admin\FormGoogleTagManagerController;
use App\Http\Controllers\Admin\FormImportController;
use App\Http\Controllers\Admin\FormMetaPixelController;
use App\Http\Controllers\Admin\FormN8nController;
use App\Http\Controllers\Admin\FormTelegramController;
use App\Http\Controllers\Admin\FormTemplateController;
use App\Http\Controllers\Admin\GoogleOAuthController;
use App\Http\Controllers\Admin\GooglePickerController;
use App\Http\Controllers\Admin\PaymentSettingController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SocialMediaSettingController;
use App\Http\Controllers\Admin\TelegramBotController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\FormAssetShowController;
use App\Http\Controllers\FormFillController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\RegionController;
use App\Http\Controllers\SubmissionController;
use App\Http\Controllers\SubmissionImportController;
use App\Http\Controllers\TwoFactorChallengeController;
use App\Http\Middleware\NoStoreResponse;
use App\Http\Middleware\PublicFormFramePolicy;
use App\Models\Form;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    return $request->user()
        ? redirect()->route('forms.index')
        : redirect()->route('login');
})->name('home');

Route::middleware([NoStoreResponse::class])->group(function () {
    Route::middleware('throttle:60,1')->group(function () {
        Route::get('/invitation/{token}', [InvitationController::class, 'show'])->name('invitation.accept');
        Route::get('/two-factor/challenge', [TwoFactorChallengeController::class, 'show'])
            ->name('two-factor.challenge');
    });

    Route::post('/invitation/{token}', [InvitationController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('invitation.store');

    Route::post('/two-factor/challenge', [TwoFactorChallengeController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('two-factor.challenge.store');
    Route::post('/two-factor/challenge/resend', [TwoFactorChallengeController::class, 'resend'])
        ->middleware('throttle:6,1')
        ->name('two-factor.challenge.resend');
});

// Redirect URL lama halaman isi form (/forms/{slug} dan /forms/{slug}/fill)
// ke URL publik kanonik /{slug}; query string (?embed=1, ?submitted=1, dst)
// dipertahankan agar link & snippet Embed WordPress lama tetap berjalan.
$redirectLegacyForm = static function (Request $request, Form $form) {
    $target = route('forms.fill', ['form' => $form->slug]);
    $query = $request->getQueryString();

    return redirect()->to($query !== null && $query !== '' ? $target.'?'.$query : $target, 301);
};

Route::middleware(['throttle:60,1'])->group(function () use ($redirectLegacyForm): void {
    Route::get('/forms/{form}', $redirectLegacyForm)->name('forms.fill.legacy.main');
    Route::get('/forms/{form}/fill', $redirectLegacyForm)->name('forms.fill.legacy');
});

Route::post('/forms/{form}/submit', [FormFillController::class, 'submit'])
    ->middleware('throttle:60,1')
    ->name('forms.submit');

// Submit & upload file publik mode embed: stateless (tanpa cookie sesi/CSRF)
// sehingga tetap berjalan saat iframe lintas domain memblokir cookie pihak ketiga.
Route::post('/embed/forms/{form}/submit', [FormFillController::class, 'submitEmbed'])
    ->middleware('throttle:60,1')
    ->name('forms.embed.submit');

Route::post('/embed/files', [FileController::class, 'storeEmbed'])
    ->middleware('throttle:60,1')
    ->name('files.embed.store');

// Upload file publik (tamu memakai guest_token; user login memakai akun).
Route::post('/files', [FileController::class, 'store'])
    ->middleware('throttle:60,1')
    ->name('files.store');

// Aset gambar form (logo/header/image field): publik hanya untuk form published.
Route::get('/form-assets/{formAsset}', [FormAssetShowController::class, 'show'])
    ->middleware('throttle:120,1')
    ->name('form-assets.show');

// Master wilayah read-only untuk dropdown wilayah, termasuk form publik tanpa login.
Route::get('/regions/{level}', [RegionController::class, 'index'])
    ->whereIn('level', RegionLevel::values())
    ->middleware('throttle:120,1')
    ->name('regions.index');

// Akses file tamu lewat URL bertanda tangan (signed) sementara.
Route::middleware('signed')->group(function () {
    Route::get('/guest-files/{file}', [FileController::class, 'guestShow'])->name('files.guest.show');
    Route::get('/guest-files/{file}/download', [FileController::class, 'guestDownload'])->name('files.guest.download');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/forms', [FormFillController::class, 'index'])->name('forms.index');
    Route::put('/forms/{form}/draft', [FormFillController::class, 'saveDraft'])->name('forms.draft.save');

    Route::get('/forms/{form}/submissions', [SubmissionController::class, 'formIndex'])
        ->middleware('can:view-submissions')
        ->name('forms.submissions.index');

    Route::get('/submissions', [SubmissionController::class, 'index'])
        ->middleware('can:view-submissions')
        ->name('submissions.index');
    Route::get('/submissions/export', [SubmissionController::class, 'export'])
        ->middleware('can:submissions.export')
        ->name('submissions.export');

    Route::middleware('can:submissions.import')->group(function () {
        Route::get('/submissions/import', [SubmissionImportController::class, 'index'])
            ->name('submissions.import.index');
        Route::post('/submissions/import', [SubmissionImportController::class, 'store'])
            ->name('submissions.import.store');
        Route::get('/submissions/import/{submissionImport}/mapping', [SubmissionImportController::class, 'editMapping'])
            ->whereNumber('submissionImport')
            ->name('submissions.import.mapping');
        Route::post('/submissions/import/{submissionImport}/mapping', [SubmissionImportController::class, 'storeMapping'])
            ->whereNumber('submissionImport')
            ->name('submissions.import.mapping.save');
        Route::get('/submissions/import/{submissionImport}', [SubmissionImportController::class, 'show'])
            ->whereNumber('submissionImport')
            ->name('submissions.import.show');
    });

    Route::get('/submissions/{submission}', [SubmissionController::class, 'show'])
        ->whereNumber('submission')
        ->middleware('can:view-submissions')
        ->name('submissions.show');
    Route::get('/submissions/{submission}/edit', [SubmissionController::class, 'edit'])
        ->whereNumber('submission')
        ->middleware('can:submissions.edit')
        ->name('submissions.edit');
    Route::put('/submissions/{submission}', [SubmissionController::class, 'update'])
        ->whereNumber('submission')
        ->middleware('can:submissions.edit')
        ->name('submissions.update');
    Route::delete('/submissions/{submission}', [SubmissionController::class, 'destroy'])
        ->whereNumber('submission')
        ->middleware('can:submissions.delete')
        ->name('submissions.destroy');
    Route::post('/submissions/{submission}/restore', [SubmissionController::class, 'restore'])
        ->whereNumber('submission')
        ->middleware('can:submissions.delete')
        ->name('submissions.restore');
    Route::patch('/submissions/{submission}/recording', [SubmissionController::class, 'updateRecording'])
        ->whereNumber('submission')
        ->middleware('can:view-submissions')
        ->name('submissions.recording.update');

    Route::get('/files/{file}', [FileController::class, 'show'])->name('files.show');
    Route::get('/files/{file}/download', [FileController::class, 'download'])->name('files.download');
});

Route::middleware(['auth', 'can:access-admin'])->prefix('admin')->group(function () {
    Route::middleware('can:forms.manage')->group(function () {
        Route::get('/forms', [FormController::class, 'index'])->name('admin.forms.index');
        Route::post('/forms', [FormController::class, 'store'])->name('admin.forms.store');
        Route::get('/forms/import', [FormImportController::class, 'index'])->name('admin.forms.import.index');
        Route::post('/forms/import/analyze', [FormImportController::class, 'analyze'])->name('admin.forms.import.analyze');
        Route::get('/forms/import/{token}', [FormImportController::class, 'review'])
            ->where('token', '[0-9a-fA-F-]{36}')
            ->name('admin.forms.import.review');
        Route::post('/forms/import/{token}', [FormImportController::class, 'store'])
            ->where('token', '[0-9a-fA-F-]{36}')
            ->name('admin.forms.import.store');
        Route::get('/forms/{form}/builder', [FormController::class, 'builder'])->name('admin.forms.builder');
        Route::put('/forms/{form}/builder', [FormController::class, 'save'])->name('admin.forms.builder.save');
        Route::put('/forms/{form}/category', [FormController::class, 'updateCategory'])
            ->name('admin.forms.category.update');
        Route::get('/forms/{form}/preview', [FormController::class, 'preview'])->name('admin.forms.preview');
        Route::delete('/forms/{form}', [FormController::class, 'destroy'])->name('admin.forms.destroy');
        Route::post('/forms/{form}/assets', [FormAssetController::class, 'store'])->name('admin.forms.assets.store');
    });

    Route::middleware('can:forms.publish')->group(function () {
        Route::post('/forms/{form}/publish', [FormController::class, 'publish'])->name('admin.forms.publish');
        Route::post('/forms/{form}/archive', [FormController::class, 'archive'])->name('admin.forms.archive');
    });

    Route::middleware('can:forms.categories.manage')->group(function () {
        Route::get('/categories', [FormCategoryController::class, 'index'])->name('admin.categories.index');
        Route::post('/categories', [FormCategoryController::class, 'store'])->name('admin.categories.store');
        Route::put('/categories/{category}', [FormCategoryController::class, 'update'])
            ->whereNumber('category')
            ->name('admin.categories.update');
    });

    Route::middleware('can:forms.templates.manage')->group(function () {
        Route::post('/forms/{form}/template', [FormTemplateController::class, 'storeFromForm'])
            ->name('admin.forms.template.store');
        Route::get('/templates', [FormTemplateController::class, 'index'])->name('admin.templates.index');
        Route::post('/templates/{template}/use', [FormTemplateController::class, 'useForm'])
            ->whereNumber('template')
            ->name('admin.templates.use');
        Route::put('/templates/{template}', [FormTemplateController::class, 'update'])
            ->whereNumber('template')
            ->name('admin.templates.update');
        Route::delete('/templates/{template}', [FormTemplateController::class, 'destroy'])
            ->whereNumber('template')
            ->name('admin.templates.destroy');
    });

    Route::middleware('can:google_sheets.manage')->group(function () {
        Route::get('/forms/{form}/integrations/google-sheets', [FormGoogleSheetController::class, 'edit'])
            ->name('admin.forms.google-sheet.edit');
        Route::post('/forms/{form}/integrations/google-sheets', [FormGoogleSheetController::class, 'store'])
            ->name('admin.forms.google-sheet.store');
        Route::put('/forms/{form}/integrations/google-sheets/{integration}', [FormGoogleSheetController::class, 'update'])
            ->name('admin.forms.google-sheet.update');
        Route::delete('/forms/{form}/integrations/google-sheets/{integration}', [FormGoogleSheetController::class, 'destroy'])
            ->name('admin.forms.google-sheet.destroy');
        Route::post('/forms/{form}/integrations/google-sheets/test', [FormGoogleSheetController::class, 'test'])
            ->name('admin.forms.google-sheet.test');
        Route::post('/forms/{form}/integrations/google-sheets/{integration}/sync', [FormGoogleSheetController::class, 'sync'])
            ->name('admin.forms.google-sheet.sync');
        Route::post('/forms/{form}/integrations/google-sheets/{integration}/logs/{log}/resend', [FormGoogleSheetController::class, 'resend'])
            ->name('admin.forms.google-sheet.resend');

        Route::get('/forms/{form}/integrations/google/connect', [GoogleOAuthController::class, 'connect'])
            ->name('admin.forms.google-sheet.connect');
        Route::get('/integrations/google/callback', [GoogleOAuthController::class, 'callback'])
            ->name('admin.google.callback');
        Route::delete('/integrations/google/accounts/{account}', [GoogleOAuthController::class, 'disconnect'])
            ->whereNumber('account')
            ->name('admin.google.accounts.disconnect');
        Route::post('/integrations/google/accounts/{account}/picker-token', [GooglePickerController::class, 'token'])
            ->whereNumber('account')
            ->name('admin.google.picker-token');
        Route::get('/integrations/google/accounts/{account}/spreadsheets/{spreadsheetId}/sheets', [GooglePickerController::class, 'sheets'])
            ->whereNumber('account')
            ->name('admin.google.spreadsheets.sheets');
        Route::post('/integrations/google/accounts/{account}/spreadsheets', [GooglePickerController::class, 'storeSpreadsheet'])
            ->whereNumber('account')
            ->name('admin.google.spreadsheets.store');
    });

    Route::middleware('can:google_tag_manager.manage')->group(function () {
        Route::get('/forms/{form}/integrations/google-tag-manager', [FormGoogleTagManagerController::class, 'edit'])
            ->name('admin.forms.google-tag-manager.edit');
        Route::put('/forms/{form}/integrations/google-tag-manager', [FormGoogleTagManagerController::class, 'update'])
            ->name('admin.forms.google-tag-manager.update');
    });

    Route::middleware('can:meta_pixel.manage')->group(function () {
        Route::get('/forms/{form}/integrations/meta-pixel', [FormMetaPixelController::class, 'edit'])
            ->name('admin.forms.meta-pixel.edit');
        Route::put('/forms/{form}/integrations/meta-pixel', [FormMetaPixelController::class, 'update'])
            ->name('admin.forms.meta-pixel.update');
    });

    Route::middleware('can:telegram.manage')->group(function () {
        Route::get('/integrations/telegram', [TelegramBotController::class, 'edit'])
            ->name('admin.integrations.telegram.edit');
        Route::put('/integrations/telegram', [TelegramBotController::class, 'update'])
            ->name('admin.integrations.telegram.update');
        Route::patch('/integrations/telegram/status', [TelegramBotController::class, 'updateStatus'])
            ->name('admin.integrations.telegram.status');
        Route::delete('/integrations/telegram', [TelegramBotController::class, 'destroy'])
            ->name('admin.integrations.telegram.destroy');
        Route::get('/forms/{form}/integrations/telegram', [FormTelegramController::class, 'edit'])
            ->name('admin.forms.telegram.edit');
        Route::put('/forms/{form}/integrations/telegram', [FormTelegramController::class, 'update'])
            ->name('admin.forms.telegram.update');
        Route::post('/forms/{form}/integrations/telegram/discover', [FormTelegramController::class, 'discover'])
            ->name('admin.forms.telegram.discover');
        Route::post('/forms/{form}/integrations/telegram/test', [FormTelegramController::class, 'test'])
            ->name('admin.forms.telegram.test');
    });

    Route::middleware('can:n8n.manage')->group(function () {
        Route::get('/forms/{form}/integrations/n8n', [FormN8nController::class, 'edit'])
            ->name('admin.forms.n8n.edit');
        Route::put('/forms/{form}/integrations/n8n', [FormN8nController::class, 'update'])
            ->name('admin.forms.n8n.update');
        Route::post('/forms/{form}/integrations/n8n/test', [FormN8nController::class, 'test'])
            ->name('admin.forms.n8n.test');
        Route::post('/forms/{form}/integrations/n8n/secret', [FormN8nController::class, 'regenerateSecret'])
            ->name('admin.forms.n8n.secret');
        Route::post('/forms/{form}/integrations/n8n/deliveries/{delivery}/resend', [FormN8nController::class, 'resend'])
            ->name('admin.forms.n8n.resend');
    });

    Route::middleware('can:users.manage')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('admin.users.index');
        Route::post('/users', [UserController::class, 'store'])->name('admin.users.store');
        Route::put('/users/{user}', [UserController::class, 'update'])
            ->whereNumber('user')
            ->name('admin.users.update');
        Route::post('/users/{user}/invitation', [UserController::class, 'resendInvitation'])
            ->whereNumber('user')
            ->name('admin.users.invitation.resend');
        Route::post('/users/{user}/two-factor/reset', [UserController::class, 'resetTwoFactor'])
            ->whereNumber('user')
            ->name('admin.users.two-factor.reset');
    });

    Route::middleware('can:roles.manage')->group(function () {
        Route::get('/roles', [RoleController::class, 'index'])->name('admin.roles.index');
        Route::post('/roles', [RoleController::class, 'store'])->name('admin.roles.store');
        Route::put('/roles/{role}', [RoleController::class, 'update'])
            ->whereNumber('role')
            ->name('admin.roles.update');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])
            ->whereNumber('role')
            ->name('admin.roles.destroy');
    });

    Route::middleware('can:history.view')->group(function () {
        Route::get('/history', [ActivityHistoryController::class, 'index'])->name('admin.history.index');
    });

    Route::middleware('can:social_media.manage')->group(function () {
        Route::get('/settings/social-media', [SocialMediaSettingController::class, 'edit'])
            ->name('admin.settings.social-media.edit');
        Route::put('/settings/social-media', [SocialMediaSettingController::class, 'update'])
            ->name('admin.settings.social-media.update');
    });

    Route::middleware('can:payment.manage')->group(function () {
        Route::get('/settings/payment', [PaymentSettingController::class, 'edit'])
            ->name('admin.settings.payment.edit');
        Route::put('/settings/payment', [PaymentSettingController::class, 'update'])
            ->name('admin.settings.payment.update');
    });
});

require __DIR__.'/settings.php';

// Halaman isi form publik & CS dengan URL kanonik root-level /{slug}.
// Didaftarkan paling akhir agar tidak menutupi route statis seperti /login,
// /forms, /admin, /settings, dll.; reserved slug juga dikecualikan oleh pola.
Route::middleware(['throttle:60,1', NoStoreResponse::class, PublicFormFramePolicy::class])
    ->get('/{form}', [FormFillController::class, 'fill'])
    ->where('form', Form::routeSlugPattern())
    ->name('forms.fill');
