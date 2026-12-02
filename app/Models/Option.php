<?php

namespace App\Models;

use Database\Factories\OptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['id', 'key', 'label', 'semantic', 'sort', 'archived', 'category'])]
class Option extends Model
{
    /** @use HasFactory<OptionFactory> */
    use HasFactory;

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'semantic' => '',
        'sort' => 0,
        'archived' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort' => 'integer',
            'archived' => 'boolean',
        ];
    }

    public function scopeForKey(Builder $query, string $key): void
    {
        $query->where('key', $key)->orderBy('sort')->orderBy('id');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('archived', false);
    }

    public function scopeArchived(Builder $query, bool $archived = true): void
    {
        $query->where('archived', $archived);
    }
}
