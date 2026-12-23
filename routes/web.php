<?php

use App\Enums\RegionLevel;
use App\Http\Controllers\Admin\FormAssetController;
use App\Http\Controllers\Admin\FormCategoryController;
use App\Http\Controllers\Admin\FormController;
use App\Http\Controllers\Admin\FormGoogleSheetController;
use App\Http\Controllers\Admin\FormTemplateController;
use App\Http\Controllers\Admin\GoogleOAuthController;
use App\Http\Controllers\Admin\GooglePickerController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\FormAssetShowController;
use App\Http\Controllers\FormFillController;
use App\Http\Controllers\RegionController;
use App\Http\Controllers\SubmissionController;
use App\Http\Middleware\NoStoreResponse;
use App\Models\Form;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    return $request->user()
        ? redirect()->route('forms.index')
        : redirect()->route('login');
})->name('home');

// Halaman isi form publik (tanpa login) untuk jamaah maupun CS.
Route::middleware(['throttle:60,1', NoStoreResponse::class])->group(function () {
    Route::get('/forms/{form}', [FormFillController::class, 'fill'])->name('forms.fill');
    Route::get('/forms/{form}/fill', fn (Form $form) => redirect()->route('forms.fill', $form))
        ->name('forms.fill.legacy');
});

Route::post('/forms/{form}/submit', [FormFillController::class, 'submit'])
    ->middleware('throttle:60,1')
    ->name('forms.submit');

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
    Route::get('/forms/{form}/submissions', [SubmissionController::class, 'formIndex'])
        ->name('forms.submissions.index');
    Route::put('/forms/{form}/draft', [FormFillController::class, 'saveDraft'])->name('forms.draft.save');

    Route::get('/submissions', [SubmissionController::class, 'index'])->name('submissions.index');
    Route::get('/submissions/export', [SubmissionController::class, 'export'])->name('submissions.export');
    Route::get('/submissions/{submission}', [SubmissionController::class, 'show'])
        ->whereNumber('submission')
        ->name('submissions.show');
    Route::get('/submissions/{submission}/edit', [SubmissionController::class, 'edit'])
        ->whereNumber('submission')
        ->name('submissions.edit');
    Route::put('/submissions/{submission}', [SubmissionController::class, 'update'])
        ->whereNumber('submission')
        ->name('submissions.update');
    Route::delete('/submissions/{submission}', [SubmissionController::class, 'destroy'])
        ->whereNumber('submission')
        ->name('submissions.destroy');
    Route::post('/submissions/{submission}/restore', [SubmissionController::class, 'restore'])
        ->whereNumber('submission')
        ->name('submissions.restore');

    Route::get('/files/{file}', [FileController::class, 'show'])->name('files.show');
    Route::get('/files/{file}/download', [FileController::class, 'download'])->name('files.download');
});

Route::middleware(['auth', 'can:access-admin'])->prefix('admin')->group(function () {
    Route::get('/forms', [FormController::class, 'index'])->name('admin.forms.index');
    Route::post('/forms', [FormController::class, 'store'])->name('admin.forms.store');
    Route::get('/forms/{form}/builder', [FormController::class, 'builder'])->name('admin.forms.builder');
    Route::put('/forms/{form}/builder', [FormController::class, 'save'])->name('admin.forms.builder.save');
    Route::put('/forms/{form}/category', [FormController::class, 'updateCategory'])
        ->name('admin.forms.category.update');
    Route::post('/forms/{form}/publish', [FormController::class, 'publish'])->name('admin.forms.publish');
    Route::post('/forms/{form}/archive', [FormController::class, 'archive'])->name('admin.forms.archive');
    Route::get('/forms/{form}/preview', [FormController::class, 'preview'])->name('admin.forms.preview');
    Route::post('/forms/{form}/assets', [FormAssetController::class, 'store'])->name('admin.forms.assets.store');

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

    Route::get('/categories', [FormCategoryController::class, 'index'])->name('admin.categories.index');
    Route::post('/categories', [FormCategoryController::class, 'store'])->name('admin.categories.store');
    Route::put('/categories/{category}', [FormCategoryController::class, 'update'])
        ->whereNumber('category')
        ->name('admin.categories.update');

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

    Route::get('/users', [UserController::class, 'index'])->name('admin.users.index');
    Route::post('/users', [UserController::class, 'store'])->name('admin.users.store');
    Route::put('/users/{user}', [UserController::class, 'update'])
        ->whereNumber('user')
        ->name('admin.users.update');
});

require __DIR__.'/settings.php';
