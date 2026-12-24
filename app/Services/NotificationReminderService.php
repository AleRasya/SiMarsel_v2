<?php

namespace App\Services;

use App\Enums\TaskStatus;
use App\Models\Content;
use App\Models\Task;
use Carbon\CarbonImmutable;

class NotificationReminderService
{
    public function send(): void
    {
        if (! config('notifications.enabled') || ! config('notifications.reminders_enabled')) {
            return;
        }

        $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
        $dates = [
            $today->toDateString() => ['task.deadline_reminder', 'due'],
            $today->addDay()->toDateString() => ['task.deadline_reminder', 'due'],
            $today->subDay()->toDateString() => ['task.overdue', 'overdue'],
        ];

        Task::query()->where(function ($query) use ($dates): void {
            foreach (array_keys($dates) as $date) {
                $query->orWhereDate('deadline', $date);
            }
        })
            ->where('status', '!=', TaskStatus::Done->value)
            ->with(['division', 'category', 'platform', 'activeAssignments.account'])
            ->get()
            ->each(function (Task $task) use ($dates, $today): void {
                [$type, $kind] = $dates[$task->deadline->format('Y-m-d')];
                $dedupeKey = $kind === 'overdue' ? 'task.overdue:'.$task->id.':'.$today->toDateString() : 'task.due:'.$task->id.':'.$today->toDateString();
                $recipientIds = $task->activeAssignments->pluck('account_id')->all();
                if ($kind === 'overdue') {
                    $recipientIds = [...$recipientIds, ...app(NotificationService::class)->taskSupervisors($task)];
                }
                app(NotificationService::class)->send($recipientIds, $type, [
                    'title' => $kind === 'overdue' ? 'Tugas melewati tenggat: '.$task->title : 'Tenggat tugas: '.$task->title,
                    'body' => 'Tenggat '.$task->deadline->format('d M Y'),
                    'action_url' => '/tasks?task='.$task->id,
                    'subject' => [
                        'type' => 'task', 'id' => $task->id, 'label' => $task->title,
                        'division_name' => $task->division?->name,
                        'category_name' => $task->category?->name,
                        'platform_name' => $task->platform?->name,
                    ],
                ], dedupeKey: $dedupeKey);
            });

        Content::query()->where(function ($query) use ($today): void {
            $query->whereDate('upload_date', $today->toDateString())->orWhereDate('upload_date', $today->addDay()->toDateString());
        })
            ->where('archived', false)
            ->whereDoesntHave('productionStatusOption', fn ($query) => $query->where('semantic', 'Posted'))
            ->with(['platform', 'pic', 'marketingUser'])
            ->get()
            ->each(function (Content $content) use ($today): void {
                app(NotificationService::class)->send([$content->pic_account_id, $content->marketing_user_id], 'content.deadline_reminder', [
                    'title' => 'Tenggat konten: '.$content->title,
                    'body' => 'Tanggal upload '.$content->upload_date->format('d M Y'),
                    'action_url' => '/creative-desk/create-konten?content='.$content->id,
                    'subject' => ['type' => 'content', 'id' => $content->id, 'label' => $content->title, 'platform_name' => $content->platform?->name],
                ], dedupeKey: 'content.due:'.$content->id.':'.$today->toDateString());
            });
    }
}
