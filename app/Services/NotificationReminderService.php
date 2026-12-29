<?php

namespace App\Services;

use App\Enums\TaskStatus;
use App\Models\Account;
use App\Models\Content;
use App\Models\Role;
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
        $activeTaskStatuses = array_map(
            fn (TaskStatus $status) => $status->value,
            array_filter(TaskStatus::cases(), fn (TaskStatus $status) => $status !== TaskStatus::Done),
        );
        $notificationService = app(NotificationService::class);
        $overdueDivisionIds = Task::query()->where('deadline', '>=', $today->subDay()->toDateString())
            ->where('deadline', '<', $today->toDateString())
            ->whereIn('status', $activeTaskStatuses)
            ->distinct()->pluck('division_id')->all();
        $supervisorsByDivision = Account::query()->where('is_active', true)->whereIn('division_id', $overdueDivisionIds)
            ->whereHas('role', fn ($query) => $query->where('code_role', Role::SUPERVISOR))
            ->get(['id', 'division_id'])->groupBy('division_id')
            ->map(fn ($accounts) => $accounts->pluck('id')->all());

        Task::query()->where('deadline', '>=', $today->subDay()->toDateString())
            ->where('deadline', '<', $today->addDays(2)->toDateString())
            ->whereIn('status', $activeTaskStatuses)
            ->with(['activeAssignments:id,task_id,account_id', 'division', 'category', 'platform'])
            ->get()
            ->each(function (Task $task) use ($dates, $today, $notificationService, $supervisorsByDivision): void {
                [$type, $kind] = $dates[$task->deadline->format('Y-m-d')];
                $dedupeKey = $kind === 'overdue' ? 'task.overdue:'.$task->id.':'.$today->toDateString() : 'task.due:'.$task->id.':'.$today->toDateString();
                $recipientIds = $task->activeAssignments->pluck('account_id')->all();
                if ($kind === 'overdue') {
                    $recipientIds = [...$recipientIds, ...($supervisorsByDivision[$task->division_id] ?? [])];
                }
                $notificationService->send($recipientIds, $type, $notificationService->taskPayload(
                    $task,
                    $kind === 'overdue' ? 'Tugas melewati tenggat: '.$task->title : 'Tenggat tugas: '.$task->title,
                    'Tenggat '.$task->deadline->locale('id')->translatedFormat('j M Y'),
                ), dedupeKey: $dedupeKey);
            });

        Content::query()->where('upload_date', '>=', $today->toDateString())
            ->where('upload_date', '<', $today->addDays(2)->toDateString())
            ->where('archived', false)
            ->whereDoesntHave('productionStatusOption', fn ($query) => $query->where('semantic', 'Posted'))
            ->with('platform')
            ->get()
            ->each(function (Content $content) use ($today): void {
                app(NotificationService::class)->send([$content->pic_account_id, $content->marketing_user_id], 'content.deadline_reminder', [
                    'title' => 'Tenggat konten: '.$content->title,
                    'body' => 'Tanggal upload '.$content->upload_date->locale('id')->translatedFormat('j M Y'),
                    'action_url' => '/creative-desk/create-konten?content='.$content->id,
                    'subject' => ['type' => 'content', 'id' => $content->id, 'label' => $content->title, 'platform_name' => $content->platform?->name],
                ], dedupeKey: 'content.due:'.$content->id.':'.$today->toDateString());
            });
    }
}
