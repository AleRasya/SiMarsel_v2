<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Division;
use App\Repositories\TaskRepository;
use App\Support\TaskPeriod;
use Carbon\CarbonImmutable;

class TaskMonitoringService
{
    public const SCOPE_REPORT = 'report';

    public const SCOPE_TASKLIST = 'tasklist';

    public const DATE_BASIS_CREATED_AT = 'created_at';

    public const DATE_BASIS_DEADLINE = 'deadline';

    public const DATE_BASES = [self::DATE_BASIS_CREATED_AT, self::DATE_BASIS_DEADLINE];

    public function __construct(private TaskRepository $tasks) {}

    /**
     * Monitoring KPIs, completion rate, and per-division and per-priority breakdowns under the given scope and
     * filters. Read-only: seeing a task here grants no right to edit it. The period only decides which tasks
     * are counted; Overdue and Due Today are always judged on the deadline against today.
     *
     * @param  array{search: ?string, division: ?string, priority: ?string, status: ?string, task_scope?: string, pic_id?: ?int, period?: ?TaskPeriod, date_basis: string, date_from: ?string, date_to: ?string}  $filters
     * @return array<string, mixed>
     */
    public function summarize(Account $account, string $scope, array $filters): array
    {
        $today = CarbonImmutable::today();
        $query = $this->tasks->monitored($account, $scope, $filters);
        $counts = $this->tasks->monitoringCounts($query, $today);
        // Priority is not part of a task summary, so those accounts get priority figures of their own tasks only.
        $priorityQuery = $account->seesAllTaskDetails() ? $query : (clone $query)->assignedTo($account);
        $counts['urgent'] = $this->tasks->monitoringCounts($priorityQuery, $today)['urgent'];

        return [
            'scope' => $this->scope($scope, $filters['task_scope'] ?? null),
            'as_of' => $today->toDateString(),
            'filters' => [...$filters, 'period' => ($filters['period'] ?? null)?->toArray()],
            'period' => $this->period($filters),
            'metrics' => [
                ...$counts,
                'completion_rate' => $this->completionRate($counts['completed'], $counts['total_tasks']),
            ],
            'by_priority' => $this->tasks->monitoringCountsByPriority($priorityQuery),
            'by_division' => $this->byDivision($this->tasks->monitoringCountsByDivision($query, $today)),
        ];
    }

    /**
     * Completed / Total × 100, rounded to two decimals; 0 when there are no tasks.
     */
    public function completionRate(int $completed, int $total): float
    {
        return $total === 0 ? 0.0 : round($completed / $total * 100, 2);
    }

    /**
     * The date the period was matched on, with a label for the page.
     *
     * @param  array{period?: ?TaskPeriod, date_basis: string, date_from: ?string, date_to: ?string}  $filters
     * @return array{basis: string, label: string, from: ?string, to: ?string, active: bool}
     */
    private function period(array $filters): array
    {
        if ($period = $filters['period'] ?? null) {
            return [
                'basis' => $period->field,
                'label' => $period->label(),
                'from' => $period->from->toDateString(),
                'to' => $period->to->toDateString(),
                'active' => true,
            ];
        }

        return [
            'basis' => $filters['date_basis'],
            'label' => $filters['date_basis'] === self::DATE_BASIS_DEADLINE ? 'Deadline' : 'Tanggal dibuat',
            'from' => $filters['date_from'],
            'to' => $filters['date_to'],
            'active' => $filters['date_from'] !== null || $filters['date_to'] !== null,
        ];
    }

    /**
     * @return array{key: string, label: string}
     */
    private function scope(string $scope, ?string $taskScope): array
    {
        // Every active account sees the tasks of every division, so only my_tasks narrows what is counted.
        return [
            'key' => $scope,
            'label' => $scope === self::SCOPE_TASKLIST && $taskScope === 'my_tasks' ? 'Tugas Saya' : 'Seluruh divisi',
        ];
    }

    /**
     * @param  array<int, array{total: int, completed: int, unfinished: int, overdue: int}>  $counts
     * @return array<int, array<string, mixed>>
     */
    private function byDivision(array $counts): array
    {
        return Division::query()
            ->whereKey(array_keys($counts))
            ->orderBy('name')
            ->get(['id', 'code_division', 'name'])
            ->map(fn (Division $division) => [
                'code_division' => $division->code_division,
                'name' => $division->name,
                ...$counts[$division->id],
                'completion_rate' => $this->completionRate($counts[$division->id]['completed'], $counts[$division->id]['total']),
            ])
            ->all();
    }
}
