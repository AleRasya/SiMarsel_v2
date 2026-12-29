<?php

use App\Services\Markaz\MarkazHeartbeat;
use App\Services\Markaz\MarkazHistoryDispatcher;
use App\Services\Markaz\MarkazManualRequestService;
use App\Services\Markaz\MarkazNotificationService;
use App\Services\Markaz\MarkazSyncDispatcher;
use App\Services\NotificationReminderService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('tasks:auto-archive')
    ->name('tasks-auto-archive')->dailyAt('01:30')->timezone('Asia/Jakarta')->onOneServer()->withoutOverlapping();

Schedule::call(fn () => app(MarkazHeartbeat::class)->beat('scheduler'))
    ->name('markaz-heartbeat')->everyMinute();

Schedule::call(fn () => app(MarkazManualRequestService::class)->dispatchPending())
    ->name('markaz-manual-requests')->everyMinute()->onOneServer()->withoutOverlapping();

Schedule::call(fn () => app(MarkazSyncDispatcher::class)->hourly())
    ->name('markaz-hourly')->hourly()->timezone('Asia/Jakarta')
    ->when(fn () => config('markaz.enabled'))->onOneServer()->withoutOverlapping();

Schedule::call(fn () => app(MarkazSyncDispatcher::class)->finalize())
    ->name('markaz-finalize')->dailyAt('03:00')->timezone('Asia/Jakarta')
    ->when(fn () => config('markaz.enabled'))->onOneServer()->withoutOverlapping();

Schedule::call(fn () => app(MarkazHistoryDispatcher::class)->reconcile())
    ->name('markaz-reconcile')->weeklyOn(1, '01:00')->timezone('Asia/Jakarta')
    ->when(fn () => config('markaz.enabled'))->onOneServer()->withoutOverlapping();

Schedule::call(fn () => app(NotificationReminderService::class)->send())
    ->name('notifications-reminders')->dailyAt('08:00')->timezone('Asia/Jakarta')
    ->when(fn () => config('notifications.enabled') && config('notifications.reminders_enabled'))
    ->onOneServer()->withoutOverlapping();

Schedule::call(fn () => app(MarkazNotificationService::class)->sendTokenExpiring())
    ->name('notifications-markaz-token')->dailyAt('08:00')->timezone('Asia/Jakarta')
    ->when(fn () => config('notifications.enabled') && config('notifications.reminders_enabled'))
    ->onOneServer()->withoutOverlapping();

Schedule::command('model:prune --model="App\\Models\\Notification"')
    ->name('notifications-prune')->weeklyOn(0, '02:00')->timezone('Asia/Jakarta')
    ->onOneServer();
