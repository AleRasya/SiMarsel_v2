<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Role;
use App\Models\Task;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class NotificationService
{
    // Popup query filters on these types, so severity must stay derived from type.
    public const ACTION_TYPES = [
        'task.assigned',
        'task.ready_review',
        'task.revision_requested',
        'content.assigned',
        'content.qc_requested',
        'content.revision_requested',
        'content.deadline_changed',
        'markaz.sync_failed',
        'markaz.token_expiring',
    ];

    public function taskPayload(Task $task, string $title, ?string $body = null, ?string $url = null): array
    {
        $task->loadMissing(['division', 'category', 'platform']);

        return [
            'title' => $title,
            'body' => $body,
            'action_url' => $url ?? '/tasks?task='.$task->id,
            'subject' => [
                'type' => 'task', 'id' => $task->id, 'label' => $task->title,
                'division_name' => $task->division?->name,
                'category_name' => $task->category?->name,
                'platform_name' => $task->platform?->name,
            ],
        ];
    }

    public function taskSupervisors(Task $task): array
    {
        return $this->activeSupervisorIds((int) $task->division_id);
    }

    /** @param int|array<int, int> $divisionIds */
    public function activeSupervisorIds(int|array $divisionIds): array
    {
        return Account::query()->where('is_active', true)->whereIn('division_id', (array) $divisionIds)
            ->whereHas('role', fn ($query) => $query->where('code_role', Role::SUPERVISOR))
            ->pluck('id')->all();
    }

    /** @param iterable<int> $recipientIds @param array<string, mixed> $data */
    public function send(iterable $recipientIds, string $type, array $data, ?Account $actor = null, ?string $dedupeKey = null): void
    {
        if (! config('notifications.enabled')) {
            return;
        }

        $payload = $this->payload($type, $data, $actor);
        $ids = collect($recipientIds)->filter()->unique()->reject(fn ($id) => (int) $id === $actor?->id)->values();
        if ($ids->isEmpty()) {
            return;
        }

        DB::afterCommit(function () use ($ids, $type, $payload, $dedupeKey): void {
            try {
                $now = now();
                $accounts = Account::query()->with('role.permissions')->whereKey($ids)->where('is_active', true)->get();
                $task = ($payload['subject']['type'] ?? null) === 'task' ? Task::withTrashed()->find($payload['subject']['id']) : null;
                $summary = $task === null ? $payload : $this->summaryOnly($payload);
                $rows = $accounts->map(fn (Account $account) => [
                    'id' => (string) Str::uuid(),
                    'type' => $type,
                    'notifiable_type' => Account::class,
                    'notifiable_id' => $account->id,
                    'dedupe_key' => $dedupeKey,
                    'data' => json_encode($task === null || $task->detailVisibleTo($account) ? $payload : $summary, JSON_THROW_ON_ERROR),
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();
                DatabaseNotification::query()->insertOrIgnore($rows);
            } catch (Throwable $exception) {
                Log::warning('Notification delivery failed.', [
                    'type' => $type,
                    'exception' => $exception::class,
                ]);
            }
        });
    }

    /**
     * The data of stored notifications as the account may see it now: access to a task can end after delivery.
     *
     * @param  Collection<int, DatabaseNotification>  $items
     * @return Collection<int, array<string, mixed>>
     */
    public function visibleData(Collection $items, Account $account): Collection
    {
        $taskId = fn (DatabaseNotification $item) => ($item->data['subject']['type'] ?? null) === 'task' ? $item->data['subject']['id'] : null;
        $tasks = $account->seesAllTaskDetails()
            ? null
            : Task::withTrashed()->with('pics')->findMany($items->map($taskId)->filter()->unique())->keyBy('id');

        return $items->map(fn (DatabaseNotification $item) => $tasks === null || $taskId($item) === null || $tasks->get($taskId($item))?->detailVisibleTo($account)
            ? $item->data
            : $this->summaryOnly($item->data));
    }

    /**
     * An account that only sees the task summary gets no comment, note, or classification.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function summaryOnly(array $data): array
    {
        return [
            ...$data,
            'body' => null,
            'subject' => array_diff_key($data['subject'], ['category_name' => null, 'platform_name' => null]),
        ];
    }

    private function payload(string $type, array $data, ?Account $actor = null): array
    {
        foreach (['title' => 100, 'body' => 120] as $key => $limit) {
            if (isset($data[$key])) {
                $data[$key] = Str::limit(strip_tags((string) $data[$key]), $limit, '');
            }
        }

        $url = $data['action_url'] ?? null;
        $data['action_url'] = is_string($url) && ! str_contains($url, '%') && preg_match('/\A(?:\/tasks\?task=[1-9]\d*|\/creative-desk\/create-konten\?content=[1-9]\d*|\/markaz)\z/', $url) === 1
            ? $url
            : null;
        $data['schema_version'] ??= 1;
        $data['module'] ??= str_starts_with($type, 'task.') ? 'task' : (str_starts_with($type, 'content.') ? 'creative_desk' : 'system');
        $data['severity'] ??= in_array($type, self::ACTION_TYPES, true) ? 'action' : 'info';
        $data['actor'] ??= $actor ? ['id' => $actor->id, 'name' => strip_tags((string) $actor->fullname)] : null;

        return $data;
    }
}
