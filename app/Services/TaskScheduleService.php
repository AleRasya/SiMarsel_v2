<?php

namespace App\Services;

use App\Models\Account;
use App\Models\CalendarEvent;
use App\Models\Task;
use App\Repositories\TaskRepository;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class TaskScheduleService
{
    public function __construct(private TaskRepository $tasks) {}

    /**
     * Schedule of a period for the Timeline: the tasks visible to the account (every division for roles with
     * task.view_all, or only active PIC tasks for Freelance) and the agendas the account may see, ordered by
     * the day they start.
     *
     * Focusing on a division keeps its visible tasks and the agendas it owns or is a target of, plus the shared
     * agendas without an owner.
     *
     * @return Collection<int, Task|CalendarEvent>
     */
    public function schedule(Account $account, CarbonInterface $from, CarbonInterface $to, ?string $division): Collection
    {
        $events = CalendarEvent::query()
            ->with(['division', 'targetDivisions'])
            ->visibleTo($account)
            ->within($from, $to)
            ->forDivision($division)
            ->orderBy('start_at')
            ->orderBy('id')
            ->get();

        return $this->tasks->scheduled($account, $from, $to, $division)
            ->toBase()
            ->merge($events)
            ->sortBy(fn (Task|CalendarEvent $item) => [$this->startOf($item), $item instanceof Task ? 0 : 1, $item->id])
            ->values();
    }

    private function startOf(Task|CalendarEvent $item): string
    {
        return $item instanceof Task
            ? ($item->start_date ?? $item->deadline)->toDateString()
            : $item->start_at->toDateString();
    }
}
