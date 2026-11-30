<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['request_id', 'dataset', 'date_from', 'date_to', 'status', 'dispatched_at', 'started_at', 'finished_at'])]
class MarkazSyncRequestUnit extends Model
{
    protected function casts(): array
    {
        return ['date_from' => 'immutable_date', 'date_to' => 'immutable_date', 'dispatched_at' => 'immutable_datetime', 'started_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(MarkazSyncRequest::class, 'request_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(SyncLog::class, 'request_unit_id')->orderBy('id');
    }
}
