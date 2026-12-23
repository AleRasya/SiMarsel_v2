<?php

namespace App\Providers;

use App\Http\Resources\AccountResource;
use App\Models\Account;
use App\Models\Role;
use App\Repositories\DashboardSnapshotCoverageRepository;
use App\Services\Markaz\MarkazHeartbeat;
use App\Support\Period\PeriodCoverageSource;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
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
        $this->app->singleton(MarkazHeartbeat::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('manage-markaz-integration', fn (Account $user) => $user->is_active
            && in_array($user->role?->code_role, [Role::ADMIN, Role::MANAGER, Role::EMPLOYEE, Role::SUPERVISOR], true));

        // An idle worker loops every few seconds and a busy one reports around each job.
        Event::listen([Looping::class, JobProcessing::class, JobProcessed::class], function (Looping|JobProcessing|JobProcessed $event) {
            if ($event->connectionName === 'markaz') {
                app(MarkazHeartbeat::class)->beat('worker');
            }
        });

        View::composer('layouts.app', function ($view) {
            $account = Auth::user()?->loadMissing(['role', 'division']);

            $view->with('currentUser', $account ? Arr::except(AccountResource::make($account)->resolve(), 'is_active') : null);
            $latest = config('notifications.enabled') && $account ? $account->notifications()->latest('created_at')->first() : null;
            $view->with('notificationState', config('notifications.enabled') && $account ? [
                'unread_count' => $account->unreadNotifications()->count(),
                'latest_id' => $latest?->id,
            ] : null);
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
        RateLimiter::for('notifications-poll', fn (Request $request) => Limit::perMinute(60)->by($this->accountRateLimitKey($request)));
        RateLimiter::for('notifications-write', fn (Request $request) => Limit::perMinute(20)->by($this->accountRateLimitKey($request)));
    }

    private function accountRateLimitKey(Request $request): string
    {
        return $request->user()?->id ? 'user:'.$request->user()->id : 'ip:'.$request->ip();
    }
}
