<?php

namespace App\Providers;

use App\Http\Resources\AccountResource;
use App\Models\Account;
use App\Models\Role;
use App\Repositories\DashboardSnapshotCoverageRepository;
use App\Support\Period\PeriodCoverageSource;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PeriodCoverageSource::class, DashboardSnapshotCoverageRepository::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('manage-markaz-integration', fn (Account $user) => $user->is_active
            && in_array($user->role?->code_role, [Role::ADMIN, Role::MANAGER, Role::EMPLOYEE, Role::SUPERVISOR], true));

        View::composer('layouts.app', function ($view) {
            $account = Auth::user()?->loadMissing(['role', 'division']);

            $view->with('currentUser', $account ? Arr::except(AccountResource::make($account)->resolve(), 'is_active') : null);
        });

        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request): array {
            $raw = $request->input('username');
            $username = is_string($raw) ? mb_strtolower(trim($raw)) : '';
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(5)->by($username.'|'.$ip),
                Limit::perMinute(30)->by('ip|'.$ip),
            ];
        });

        RateLimiter::for('exports', fn (Request $request) => Limit::perMinute(5)->by($this->accountRateLimitKey($request)));
        RateLimiter::for('promo-bulk', fn (Request $request) => Limit::perMinute(5)->by($this->accountRateLimitKey($request)));
        RateLimiter::for('task-evidence', fn (Request $request) => Limit::perMinute(20)->by($this->accountRateLimitKey($request)));
        RateLimiter::for('markaz-token', fn (Request $request) => Limit::perMinute(5)->by($this->accountRateLimitKey($request)));
    }

    private function accountRateLimitKey(Request $request): string
    {
        return $request->user()?->id ? 'user:'.$request->user()->id : 'ip:'.$request->ip();
    }
}
