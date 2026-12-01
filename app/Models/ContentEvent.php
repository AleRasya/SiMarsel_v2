<?php

namespace App\Models;

use Database\Factories\ContentEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only history entry for Create Konten stored in the events table.
 * Named ContentEvent to avoid colliding with Laravel's Event facade.
 */
#[Fillable(['content_id', 'user_id', 'field', 'from_value', 'to_value', 'reason', 'at'])]
class ContentEvent extends Model
{
    /** @use HasFactory<ContentEventFactory> */
    use HasFactory;

    protected $table = 'events';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'at' => 'datetime',
        ];
    }

    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class, 'content_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'user_id');
    }
}
