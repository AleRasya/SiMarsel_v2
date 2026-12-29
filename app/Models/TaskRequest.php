<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A Supervisor's proposal to add a PIC from another division or to forward a task to another division. Nothing about
 * the task changes until it is approved.
 */
#[Fillable(['task_id', 'type', 'account_id', 'division_id', 'from_division_id', 'requested_by', 'note', 'status', 'decided_by', 'decision_note', 'decided_at'])]
class TaskRequest extends Model
{
    public const PIC = 'pic';

    public const FORWARD = 'forward';

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    /**
     * Void because the task moved to another division or was reopened while the request was still pending, or the
     * candidate PIC changed division and was proposed again.
     */
    public const CANCELLED = 'cancelled';

    public const STATUS_LABELS = [
        self::PENDING => 'Menunggu persetujuan',
        self::APPROVED => 'Disetujui',
        self::REJECTED => 'Ditolak',
        self::CANCELLED => 'Dibatalkan',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'requested_by');
    }

    /**
     * Admin, a Manager, or the Supervisor of the destination division; never the one who filed it.
     */
    public function decidableBy(Account $account): bool
    {
        return $account->is_active
            && $account->id !== $this->requested_by
            && $account->hasPermission(Permission::TASK_ASSIGN)
            && ($account->assignsPicsAcrossDivisions()
                || ($account->isSupervisor() && $this->division_id !== null && $account->division_id === $this->division_id));
    }

    public function summary(): string
    {
        return $this->type === self::PIC
            ? 'Tambah PIC lintas divisi: '.($this->account?->fullname ?? '-')
            : 'Forward kepemilikan ke '.($this->division?->name ?? '-');
    }
}
