<?php

namespace App\Providers;

use App\Http\Resources\AccountResource;
use App\Models\Account;
use App\Models\Role;
use App\Repositories\DashboardSnapshotCoverageRepository;
use App\Support\Period\PeriodCoverageSource;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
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
    }
}
