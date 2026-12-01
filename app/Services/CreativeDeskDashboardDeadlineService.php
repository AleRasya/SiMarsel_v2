<?php

namespace App\Services;

use App\Repositories\CreativeDeskDashboardRepository;
use App\Support\CreativeDeskDashboardFilter;
use Carbon\CarbonImmutable;

class CreativeDeskDashboardDeadlineService
{
    public const UPCOMING_DAYS = 3;

    private const DEADLINE_DATE_COLUMN = 'upload_date';

    public function __construct(private CreativeDeskDashboardRepository $repository) {}

    /**
     * Classify unpublished contents into Upcoming, Due Today, and Overdue based on contents.upload_date in WIB.
     *
     * @return array<string, mixed>
     */
    public function summary(CreativeDeskDashboardFilter $filter): array
    {
        $today = CarbonImmutable::now(CreativeDeskDashboardFilter::TIMEZONE)->startOfDay();
        $todayDate = $today->toDateString();
        $upcomingStart = $today->addDay();
        $upcomingEnd = $today->addDays(self::UPCOMING_DAYS);
        $overdueEnd = $today->subDay();

        // Trend/Urgent contents are not excluded from deadline monitoring; only unpublished contents with upload_date are counted.
        $counts = $this->repository
            ->contentsQuery($filter, dateColumn: self::DEADLINE_DATE_COLUMN)
            ->whereNotNull('contents.upload_date')
            ->whereNull('contents.published_date')
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN contents.upload_date >= ? AND contents.upload_date <= ? THEN 1 ELSE 0 END), 0) as upcoming_count, '.
                'COALESCE(SUM(CASE WHEN contents.upload_date = ? THEN 1 ELSE 0 END), 0) as due_today_count, '.
                'COALESCE(SUM(CASE WHEN contents.upload_date < ? THEN 1 ELSE 0 END), 0) as overdue_count',
                [$upcomingStart->toDateString(), $upcomingEnd->toDateString(), $todayDate, $todayDate],
            )
            ->first();

        $periodFrom = $filter->startAt->startOfDay();
        $periodTo = $filter->endAt->startOfDay();

        [$upcomingFrom, $upcomingTo] = $this->intersectRange($periodFrom, $periodTo, $upcomingStart, $upcomingEnd);
        [$dueTodayFrom, $dueTodayTo] = $this->intersectRange($periodFrom, $periodTo, $today, $today);
        [$overdueFrom, $overdueTo] = $this->intersectRange($periodFrom, $periodTo, null, $overdueEnd);

        return [
            'filter' => $filter->toArray(),
            'today' => $todayDate,
            'timezone' => CreativeDeskDashboardFilter::TIMEZONE,
            'upcoming_days' => self::UPCOMING_DAYS,
            'categories' => [
                [
                    'key' => 'upcoming',
                    'label' => 'Upcoming',
                    'count' => (int) ($counts->upcoming_count ?? 0),
                    'deadline_from' => $upcomingFrom,
                    'deadline_to' => $upcomingTo,
                ],
                [
                    'key' => 'due_today',
                    'label' => 'Due Today',
                    'count' => (int) ($counts->due_today_count ?? 0),
                    'deadline_from' => $dueTodayFrom,
                    'deadline_to' => $dueTodayTo,
                ],
                [
                    'key' => 'overdue',
                    'label' => 'Overdue',
                    'count' => (int) ($counts->overdue_count ?? 0),
                    'deadline_from' => $overdueFrom,
                    'deadline_to' => $overdueTo,
                ],
            ],
        ];
    }

    /**
     * Effective inclusive date intersection between the active filter period and a category range.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function intersectRange(
        CarbonImmutable $periodFrom,
        CarbonImmutable $periodTo,
        ?CarbonImmutable $categoryFrom,
        CarbonImmutable $categoryTo,
    ): array {
        $from = $categoryFrom !== null && $categoryFrom->gt($periodFrom) ? $categoryFrom : $periodFrom;
        $to = $categoryTo->lt($periodTo) ? $categoryTo : $periodTo;

        if ($from->gt($to)) {
            return [null, null];
        }

        return [$from->toDateString(), $to->toDateString()];
    }
}
