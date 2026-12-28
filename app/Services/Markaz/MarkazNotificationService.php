<?php

namespace App\Services\Markaz;

use App\Exceptions\InvalidMarkazTransactionException;
use App\Exceptions\MarkazApiException;
use App\Jobs\Markaz\SyncMarkazUnit;
use App\Models\Account;
use App\Models\MarkazApiToken;
use App\Models\Platform;
use App\Models\SyncLog;
use App\Services\NotificationService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Throwable;

class MarkazNotificationService
{
    private const ERROR_CODES = [
        'connection_failed', 'http_error', 'request_busy', 'unit_busy', 'local_rate_limit',
        'invalid_execution_configuration', 'token_missing_or_expired', 'token_rejected', 'invalid_payload',
        'invalid_token', 'invalid_base_url', 'invalid_timeout_configuration', 'invalid_downloader',
        'invalid_json', 'invalid_envelope', 'invalid_pagination', 'inconsistent_pagination', 'unknown_platform',
        'database_error', 'job_terminated', 'unknown_error',
    ];

    public function syncFailed(SyncMarkazUnit $job, ?Throwable $exception): void
    {
        if (! config('notifications.enabled')) {
            return;
        }

        $date = now('Asia/Jakarta')->toDateString();
        $wibStart = now('Asia/Jakarta')->startOfDay();
        $start = $wibStart->copy()->setTimezone(config('app.timezone'));
        $end = $wibStart->copy()->addDay()->setTimezone(config('app.timezone'));
        $units = SyncLog::query()
            ->where('finished_at', '>=', $start)->where('finished_at', '<', $end)
            ->orderBy('finished_at')->orderBy('id')
            ->get(['platform_id', 'sync_type', 'date_from', 'date_to', 'status'])
            // Later logs overwrite earlier ones: a unit that succeeded on retry is no longer failed.
            ->keyBy(fn ($log) => $log->platform_id.':'.$log->sync_type.':'.$log->getRawOriginal('date_from').':'.$log->getRawOriginal('date_to'))
            ->filter(fn ($log) => in_array($log->status, ['failed', 'partial'], true))
            ->push((object) ['platform_id' => $job->platformId, 'sync_type' => $job->dataset])
            ->unique(fn ($unit) => $unit->platform_id.':'.$unit->sync_type)
            ->values();
        $platforms = Platform::query()->whereKey($units->pluck('platform_id'))->pluck('name', 'id');
        $unitPayload = $units->map(fn ($unit) => [
            'platform_id' => (int) $unit->platform_id,
            'platform_name' => $platforms[$unit->platform_id] ?? null,
            'dataset' => $unit->sync_type,
        ])->all();
        $unitNames = collect($unitPayload)->map(fn ($unit) => ($unit['platform_name'] ?? 'Platform '.$unit['platform_id']).' ('.$unit['dataset'].')');
        $unitName = $unitNames->implode(', ');
        $errorCode = $this->errorCode($exception);

        // shortcut: the first failure owns the daily alert; later failed units are suppressed for that WIB date.
        app(NotificationService::class)->send($this->authorizedAccountIds(), 'markaz.sync_failed', [
            'title' => 'Sinkronisasi Markaz gagal: '.$units->count().' unit',
            'body' => $unitName,
            'action_url' => '/markaz',
            'subject' => ['type' => 'markaz', 'id' => $job->platformId, 'label' => 'Sinkronisasi Markaz'],
            'error_code' => $errorCode,
            'failed_units_count' => $units->count(),
            'units' => $unitPayload,
            'date' => $date,
        ], dedupeKey: 'markaz.fail:'.$date);
    }

    public function sendTokenExpiring(): void
    {
        if (! config('notifications.enabled') || ! config('notifications.reminders_enabled')) {
            return;
        }

        $token = MarkazApiToken::query()->latest('id')->first();
        if (! $token || $token->expires_at === null || $token->expires_at->gt(now()->addDays(3))) {
            return;
        }

        $date = now('Asia/Jakarta')->toDateString();
        $state = $token->expires_at->lte(now()) ? 'expired' : 'expiring';
        app(NotificationService::class)->send($this->authorizedAccountIds(), 'markaz.token_expiring', [
            'title' => $state === 'expired' ? 'Token Markaz kedaluwarsa' : 'Token Markaz segera kedaluwarsa',
            'body' => 'Berlaku sampai '.$token->expires_at->timezone('Asia/Jakarta')->format('d M Y'),
            'action_url' => '/markaz',
            'subject' => ['type' => 'markaz', 'id' => $token->id, 'label' => 'Token Markaz'],
            'token_id' => $token->id,
            'expires_at' => $token->expires_at->toIso8601String(),
            'state' => $state,
        ], dedupeKey: 'markaz.token:'.$token->id.':'.$date);
    }

    private function authorizedAccountIds(): array
    {
        return Account::query()->where('is_active', true)->with('role')->get()
            ->filter(fn (Account $account) => Gate::forUser($account)->allows('manage-markaz-integration'))
            ->modelKeys();
    }

    private function errorCode(?Throwable $exception): string
    {
        $code = match (true) {
            $exception instanceof MarkazApiException => in_array($exception->reason, ['invalid_json', 'invalid_envelope', 'invalid_pagination', 'inconsistent_pagination'], true)
                ? 'invalid_payload'
                : $exception->reason,
            $exception instanceof QueryException => 'database_error',
            $exception instanceof InvalidMarkazTransactionException, $exception instanceof InvalidArgumentException => 'invalid_payload',
            $exception === null => 'job_terminated',
            default => 'unknown_error',
        };

        return in_array($code, self::ERROR_CODES, true) ? $code : 'unknown_error';
    }
}
