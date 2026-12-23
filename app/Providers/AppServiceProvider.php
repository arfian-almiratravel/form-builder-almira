<?php

namespace App\Providers;

use App\Models\Submission;
use App\Models\User;
use App\Policies\UserPolicy;
use App\Services\GoogleSheets\GoogleApiSheetsGateway;
use App\Services\GoogleSheets\GoogleSheetsGateway;
use App\Support\PermissionCatalog;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(GoogleSheetsGateway::class, GoogleApiSheetsGateway::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach (PermissionCatalog::keys() as $permission) {
            Gate::define($permission, fn (User $user): bool => $user->hasPermission($permission));
        }

        Gate::define('access-admin', fn (User $user): bool => $user->hasAnyPermission(PermissionCatalog::adminAreaKeys()));
        Gate::define(
            'view-submissions',
            fn (User $user): bool => $user->hasAnyPermission([
                PermissionCatalog::SUBMISSIONS_VIEW,
                PermissionCatalog::SUBMISSIONS_DELETE,
            ]),
        );
        Gate::policy(User::class, UserPolicy::class);

        Route::bind('submission', static function (string $value): Submission {
            if (preg_match('/^[1-9][0-9]*$/', $value) !== 1) {
                abort(404);
            }

            /** @var Submission $submission */
            $submission = Submission::withTrashed()->whereKey((int) $value)->firstOrFail();

            return $submission;
        });
    }
}
