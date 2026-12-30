<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Notifications\DatabaseNotification;

class Notification extends DatabaseNotification
{
    use MassPrunable;

    public function prunable(): Builder
    {
        return static::query()->where(function (Builder $query): void {
            $query->where(function (Builder $read): void {
                $read->whereNotNull('read_at')
                    ->where('read_at', '<', now()->subDays((int) config('notifications.prune_read_days', 90)));
            })->orWhere(function (Builder $unread): void {
                $unread->whereNull('read_at')
                    ->where('created_at', '<', now()->subDays((int) config('notifications.prune_unread_days', 180)));
            });
        });
    }
}
