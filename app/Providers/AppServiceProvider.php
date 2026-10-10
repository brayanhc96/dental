<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\User;
use App\Policies\DocumentTemplatePolicy;
use Illuminate\Auth\AuthManager;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::before(function ($user, string $ability) {
            return $user instanceof User && $user->hasRole(UserRole::Admin->value) ? true : null;
        });

        Gate::define('issue-prescription', function (User $user, Patient $patient): bool {
            return app(DocumentTemplatePolicy::class)->issuePrescription($user, $patient);
        });
        Gate::define('issue-consent', function (User $user, Patient $patient): bool {
            return app(DocumentTemplatePolicy::class)->issueConsent($user, $patient);
        });

        Auth::resolved(function (AuthManager $auth): void {
            $guard = $auth->guard('web');
            if ($guard instanceof SessionGuard) {
                $guard->setRememberDuration(60 * 24 * 30);
            }
        });
    }
}
