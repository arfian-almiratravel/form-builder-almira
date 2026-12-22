<?php

namespace App\Providers;

use App\Models\Submission;
use App\Models\User;
use App\Policies\UserPolicy;
use App\Services\GoogleSheets\GoogleApiSheetsGateway;
use App\Services\GoogleSheets\GoogleSheetsGateway;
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
        Gate::define('access-admin', fn (User $user): bool => $user->isAdmin());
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
