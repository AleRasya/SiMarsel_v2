<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['platform_id', 'requested_by', 'dataset', 'date_from', 'date_to', 'cycle_at', 'status', 'started_at', 'finished_at', 'expired_at'])]
class MarkazSyncRequest extends Model
{
    public const ACTIVE_STATUSES = ['queued', 'running'];

    protected function casts(): array
    {
        return ['date_from' => 'immutable_date', 'date_to' => 'immutable_date', 'cycle_at' => 'immutable_datetime', 'started_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime', 'expired_at' => 'immutable_datetime'];
    }

    public function platform(): BelongsTo
    {
        return $this->belongsTo(Platform::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'requested_by');
    }

    public function units(): HasMany
    {
        return $this->hasMany(MarkazSyncRequestUnit::class, 'request_id')->orderBy('id');
    }
}
