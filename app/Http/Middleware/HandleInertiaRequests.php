<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\SubmissionRecordingService;
use App\Support\PermissionCatalog;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => [
                        'id' => $user->role->id,
                        'slug' => $user->role->slug,
                        'name' => $user->role->name,
                    ],
                ] : null,
                'permissions' => $user?->permissionKeys() ?? [],
                'can' => [
                    'manageForms' => $user?->hasPermission(PermissionCatalog::FORMS_MANAGE) ?? false,
                    'publishForms' => $user?->hasPermission(PermissionCatalog::FORMS_PUBLISH) ?? false,
                    'manageCategories' => $user?->hasPermission(PermissionCatalog::FORMS_CATEGORIES_MANAGE) ?? false,
                    'manageTemplates' => $user?->hasPermission(PermissionCatalog::FORMS_TEMPLATES_MANAGE) ?? false,
                    'viewSubmissions' => $user?->hasAnyPermission([
                        PermissionCatalog::SUBMISSIONS_VIEW,
                        PermissionCatalog::SUBMISSIONS_DELETE,
                    ]) ?? false,
                    'exportSubmissions' => $user?->hasPermission(PermissionCatalog::SUBMISSIONS_EXPORT) ?? false,
                    'editSubmissions' => $user?->hasPermission(PermissionCatalog::SUBMISSIONS_EDIT) ?? false,
                    'deleteSubmissions' => $user?->hasPermission(PermissionCatalog::SUBMISSIONS_DELETE) ?? false,
                    'importSubmissions' => $user?->hasPermission(PermissionCatalog::SUBMISSIONS_IMPORT) ?? false,
                    'manageUsers' => $user?->hasPermission(PermissionCatalog::USERS_MANAGE) ?? false,
                    'manageRoles' => $user?->hasPermission(PermissionCatalog::ROLES_MANAGE) ?? false,
                    'manageGoogleSheets' => $user?->hasPermission(PermissionCatalog::GOOGLE_SHEETS_MANAGE) ?? false,
                    'manageGoogleTagManager' => $user?->hasPermission(PermissionCatalog::GOOGLE_TAG_MANAGER_MANAGE) ?? false,
                    'manageMetaPixel' => $user?->hasPermission(PermissionCatalog::META_PIXEL_MANAGE) ?? false,
                    'manageTelegram' => $user?->hasPermission(PermissionCatalog::TELEGRAM_MANAGE) ?? false,
                    'manageN8n' => $user?->hasPermission(PermissionCatalog::N8N_MANAGE) ?? false,
                    'manageSocialMedia' => $user?->hasPermission(PermissionCatalog::SOCIAL_MEDIA_MANAGE) ?? false,
                    'managePayment' => $user?->hasPermission(PermissionCatalog::PAYMENT_MANAGE) ?? false,
                    'viewHistory' => $user?->hasPermission(PermissionCatalog::HISTORY_VIEW) ?? false,
                ],
            ],
            'submissionUnrecordedCount' => function () use ($user): int {
                if (! $user instanceof User) {
                    return 0;
                }

                return app(SubmissionRecordingService::class)->unrecordedCountFor($user);
            },
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'info' => fn () => $request->session()->get('info'),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
