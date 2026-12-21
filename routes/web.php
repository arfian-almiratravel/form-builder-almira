<?php

use App\Enums\RegionLevel;
use App\Http\Controllers\Admin\FormAssetController;
use App\Http\Controllers\Admin\FormCategoryController;
use App\Http\Controllers\Admin\FormController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\FormAssetShowController;
use App\Http\Controllers\FormFillController;
use App\Http\Controllers\RegionController;
use App\Http\Controllers\SubmissionController;
use App\Http\Middleware\NoStoreResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    return $request->user()
        ? redirect()->route('forms.index')
        : redirect()->route('login');
})->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('/regions/{level}', [RegionController::class, 'index'])
        ->whereIn('level', RegionLevel::values())
        ->name('regions.index');

    Route::get('/forms', [FormFillController::class, 'index'])->name('forms.index');
    Route::get('/forms/{form}/submissions', [SubmissionController::class, 'formIndex'])
        ->whereNumber('form')
        ->name('forms.submissions.index');
    Route::get('/forms/{form}/fill', [FormFillController::class, 'fill'])
        ->middleware(NoStoreResponse::class)
        ->name('forms.fill');
    Route::put('/forms/{form}/draft', [FormFillController::class, 'saveDraft'])->name('forms.draft.save');
    Route::post('/forms/{form}/submit', [FormFillController::class, 'submit'])->name('forms.submit');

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

    Route::post('/files', [FileController::class, 'store'])->name('files.store');
    Route::get('/files/{file}', [FileController::class, 'show'])->name('files.show');
    Route::get('/files/{file}/download', [FileController::class, 'download'])->name('files.download');

    Route::get('/form-assets/{formAsset}', [FormAssetShowController::class, 'show'])->name('form-assets.show');
});

Route::middleware(['auth', 'can:access-admin'])->prefix('admin')->group(function () {
    Route::get('/forms', [FormController::class, 'index'])->name('admin.forms.index');
    Route::post('/forms', [FormController::class, 'store'])->name('admin.forms.store');
    Route::get('/forms/{form}/builder', [FormController::class, 'builder'])->name('admin.forms.builder');
    Route::put('/forms/{form}/builder', [FormController::class, 'save'])->name('admin.forms.builder.save');
    Route::put('/forms/{form}/category', [FormController::class, 'updateCategory'])
        ->whereNumber('form')
        ->name('admin.forms.category.update');
    Route::post('/forms/{form}/publish', [FormController::class, 'publish'])->name('admin.forms.publish');
    Route::post('/forms/{form}/archive', [FormController::class, 'archive'])->name('admin.forms.archive');
    Route::get('/forms/{form}/preview', [FormController::class, 'preview'])->name('admin.forms.preview');
    Route::post('/forms/{form}/assets', [FormAssetController::class, 'store'])->name('admin.forms.assets.store');

    Route::get('/categories', [FormCategoryController::class, 'index'])->name('admin.categories.index');
    Route::post('/categories', [FormCategoryController::class, 'store'])->name('admin.categories.store');
    Route::put('/categories/{category}', [FormCategoryController::class, 'update'])
        ->whereNumber('category')
        ->name('admin.categories.update');

    Route::get('/users', [UserController::class, 'index'])->name('admin.users.index');
    Route::post('/users', [UserController::class, 'store'])->name('admin.users.store');
    Route::put('/users/{user}', [UserController::class, 'update'])
        ->whereNumber('user')
        ->name('admin.users.update');
});

require __DIR__.'/settings.php';
