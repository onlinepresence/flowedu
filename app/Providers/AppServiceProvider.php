<?php

namespace App\Providers;

use App\Models\School;
use App\Models\User;
use App\Policies\UserPolicy;
use App\Services\AdminNavPermissionService;
use App\Services\NavigationLicenceService;
use App\Services\SchoolLicenceService;
use App\Services\Sms\SmsSettings;
use App\Services\SpreadsheetImportService;
use App\Services\StudentLicenceCapService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(SchoolLicenceService::class);
        $this->app->singleton(StudentLicenceCapService::class);
        $this->app->singleton(NavigationLicenceService::class);
        $this->app->singleton(AdminNavPermissionService::class);
        $this->app->singleton(SpreadsheetImportService::class);
        $this->app->singleton(SmsSettings::class);

        // Load global helper functions
        require_once app_path('Helpers/helpers.php');
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Single-connection demo: identical code, mail forced to log driver.
        if ((bool) config('college.demo_mode', false)) {
            config(['mail.default' => 'log']);
        }

        Schema::defaultStringLength(191);
        Gate::policy(User::class, UserPolicy::class);

        // Per-request SMS rate limit (a broadcast chunk is one request).
        // The callback receives the job in queue context, so it takes no
        // typed request argument.
        RateLimiter::for('sms-send', function (): Limit {
            return Limit::perMinute(max(1, (int) (config('sms.rate_limits.sms-send') ?? 30)))->by('sms');
        });

        Gate::before(function (?User $user, string $ability): ?bool {
            if ($user === null || ! str_starts_with($ability, 'admin.')) {
                return null;
            }
            if ($user->isAdminOwner()) {
                return true;
            }
            if ($user->type === 'admin' && $user->adminRoleSlug() === 'system_admin') {
                return true;
            }

            return null;
        });

        foreach (array_keys(config('college.admin_permissions', [])) as $slug) {
            Gate::define('admin.'.$slug, function (User $user) use ($slug): bool {
                if ($user->type !== 'admin' && $user->type !== 'staff') {
                    return false;
                }

                return in_array($slug, $user->adminPermissionSlugs(), true);
            });
        }

        View::composer('layouts.guest', function ($view): void {
            $name = Route::currentRouteName();
            $byRoute = [
                'register' => [
                    'light' => 'images/auth/create-account-office.jpeg',
                    'dark' => 'images/auth/create-account-office-dark.jpeg',
                ],
                'password.request' => [
                    'light' => 'images/auth/forgot-password-office.jpeg',
                    'dark' => 'images/auth/forgot-password-office-dark.jpeg',
                ],
                'password.reset' => [
                    'light' => 'images/auth/forgot-password-office.jpeg',
                    'dark' => 'images/auth/forgot-password-office-dark.jpeg',
                ],
            ];
            $pair = $byRoute[$name] ?? [
                'light' => 'images/auth/login-office.jpeg',
                'dark' => 'images/auth/login-office-dark.jpeg',
            ];

            // Per-school lockup: once a school is active, auth forms carry
            // its logo + name so users trust the portal is really theirs.
            $brandSchool = School::current();
            $schoolReady = $brandSchool !== null && (bool) $brandSchool->ready;
            $view->with([
                'authHeroLight' => $pair['light'],
                'authHeroDark' => $pair['dark'],
                'authBrandLogo' => ($schoolReady && $brandSchool->logo)
                    ? asset('storage/'.$brandSchool->logo)
                    : asset('images/flowedu-logo.png'),
                'authBrandName' => ($schoolReady && trim((string) $brandSchool->name) !== '')
                    ? $brandSchool->name
                    : config('app.name'),
                'authSchoolReady' => $schoolReady,
                'authSchoolName' => $schoolReady ? $brandSchool->name : null,
            ]);
        });
    }
}
