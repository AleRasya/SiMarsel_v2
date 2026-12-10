<?php

namespace App\Services;

use App\Repositories\CreativeDeskDashboardRepository;
use App\Support\CreativeDeskDashboardFilter;
use Carbon\CarbonImmutable;

class CreativeDeskDashboardDeadlineService
{
    public const UPCOMING_DAYS = 3;

    public function __construct(private CreativeDeskDashboardRepository $repository) {}

    /**
     * Classify active non-Posted contents into Upcoming, Due Today, and Overdue based on contents.upload_date in WIB.
     *
     * @return array<string, mixed>
     */
    public function summary(CreativeDeskDashboardFilter $filter): array
    {
        $today = CarbonImmutable::now(CreativeDeskDashboardFilter::TIMEZONE)->startOfDay();
        $todayDate = $today->toDateString();
        $upcomingStart = $today->addDay();
        $upcomingEnd = $today->addDays(self::UPCOMING_DAYS);
        $overdueEndDate = $today->subDay()->toDateString();

        $periodFrom = $filter->startAt->startOfDay();
        $periodTo = $filter->endAt->startOfDay();

        [$upcomingFromDate, $upcomingToDate] = $this->intersectRange($periodFrom, $periodTo, $upcomingStart, $upcomingEnd);
        [$dueTodayFromDate, $dueTodayToDate] = $this->intersectRange($periodFrom, $periodTo, $today, $today);

        $upcomingFrom = $upcomingFromDate?->toDateString();
        $upcomingTo = $upcomingToDate?->toDateString();
        $dueTodayFrom = $dueTodayFromDate?->toDateString();
        $dueTodayTo = $dueTodayToDate?->toDateString();

        $upperBoundExclusive = ($upcomingToDate?->addDay() ?? $dueTodayToDate?->addDay() ?? $today)->toDateString();

        $selectClauses = [];
        $bindings = [];

        if ($upcomingFrom !== null && $upcomingTo !== null) {
            $selectClauses[] = 'COALESCE(SUM(CASE WHEN contents.upload_date >= ? AND contents.upload_date <= ? THEN 1 ELSE 0 END), 0) as upcoming_count';
            $bindings[] = $upcomingFrom;
            $bindings[] = $upcomingTo;
        } else {
            $selectClauses[] = '0 as upcoming_count';
        }

        if ($dueTodayFrom !== null) {
            $selectClauses[] = 'COALESCE(SUM(CASE WHEN contents.upload_date = ? THEN 1 ELSE 0 END), 0) as due_today_count';
            $bindings[] = $todayDate;
        } else {
            $selectClauses[] = '0 as due_today_count';
        }

        $selectClauses[] = 'COALESCE(SUM(CASE WHEN contents.upload_date < ? THEN 1 ELSE 0 END), 0) as overdue_count';
        $bindings[] = $todayDate;

        // Overdue stays unbounded by period so prior-month backlog remains visible; Trend/Urgent are not excluded.
        $query = $this->repository
            ->contentsQuery($filter, dateColumn: null)
            ->whereNotNull('contents.upload_date')
            ->where('contents.upload_date', '<', $upperBoundExclusive);

        $counts = $this->repository
            ->applyNotPostedStatus($query)
            ->selectRaw(implode(', ', $selectClauses), $bindings)
            ->first();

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
                    'deadline_from' => null,
                    'deadline_to' => $overdueEndDate,
                ],
            ],
        ];
    }

    /**
     * Inclusive WIB date range of a deadline category; null means open-ended.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public function categoryRange(string $category): array
    {
        $today = CarbonImmutable::now(CreativeDeskDashboardFilter::TIMEZONE)->startOfDay();

        return match ($category) {
            'upcoming' => [$today->addDay()->toDateString(), $today->addDays(self::UPCOMING_DAYS)->toDateString()],
            'due_today' => [$today->toDateString(), $today->toDateString()],
            default => [null, $today->subDay()->toDateString()],
        };
    }

    /**
     * Effective inclusive date intersection between the active filter period and a category range.
     *
     * @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable}
     */
    private function intersectRange(
        CarbonImmutable $periodFrom,
        CarbonImmutable $periodTo,
        CarbonImmutable $categoryFrom,
        CarbonImmutable $categoryTo,
    ): array {
        $from = $categoryFrom->gt($periodFrom) ? $categoryFrom : $periodFrom;
        $to = $categoryTo->lt($periodTo) ? $categoryTo : $periodTo;

        if ($from->gt($to)) {
            return [null, null];
        }

        return [$from, $to];
    }
}
