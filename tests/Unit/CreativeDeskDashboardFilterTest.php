<?php

namespace Tests\Unit;

use App\Support\CreativeDeskDashboardFilter;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class CreativeDeskDashboardFilterTest extends TestCase
{
    public function test_current_month_resolves_full_calendar_month_in_asia_jakarta(): void
    {
        $utcRollover = CarbonImmutable::create(2026, 11, 30, 17, 0, 0, 'UTC');

        $filter = CreativeDeskDashboardFilter::currentMonth(now: $utcRollover);

        $this->assertSame(CreativeDeskDashboardFilter::MODE_CURRENT_MONTH, $filter->mode);
        $this->assertSame('2026-12', $filter->month);
        $this->assertSame('2026-12-01', $filter->dateFrom());
        $this->assertSame('2026-12-31', $filter->dateTo());
        $this->assertSame('2026-12-01 00:00:00', $filter->startAtString());
        $this->assertSame('2026-12-31 23:59:59', $filter->endAtString());
        $this->assertSame('2026-12-01T00:00:00+07:00', $filter->toArray()['start_at']);
        $this->assertSame('2026-12-31T23:59:59+07:00', $filter->toArray()['end_at']);
        $this->assertSame('Asia/Jakarta', $filter->toArray()['timezone']);
    }

    public function test_current_month_just_before_jakarta_midnight_stays_in_previous_month(): void
    {
        $utcBeforeMidnightWib = CarbonImmutable::create(2026, 11, 30, 16, 59, 59, 'UTC');

        $filter = CreativeDeskDashboardFilter::currentMonth(now: $utcBeforeMidnightWib);

        $this->assertSame('2026-11', $filter->month);
        $this->assertSame('2026-11-01', $filter->dateFrom());
        $this->assertSame('2026-11-30', $filter->dateTo());
    }

    public function test_month_mode_handles_leap_year_and_short_months_without_day_overflow(): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 1, 31, 12, 0, 0, 'Asia/Jakarta'));

        $febLeap = CreativeDeskDashboardFilter::month('2024-02');
        $febNonLeap = CreativeDeskDashboardFilter::month('2026-02');

        $this->assertSame('2024-02-01', $febLeap->dateFrom());
        $this->assertSame('2024-02-29', $febLeap->dateTo());
        $this->assertSame('2026-02-01', $febNonLeap->dateFrom());
        $this->assertSame('2026-02-28', $febNonLeap->dateTo());
    }

    public function test_date_range_sets_month_to_null_and_normalizes_array_values(): void
    {
        $from = CarbonImmutable::createFromFormat('!Y-m-d', '2026-11-05', 'Asia/Jakarta');
        $to = CarbonImmutable::createFromFormat('!Y-m-d', '2026-11-20', 'Asia/Jakarta');

        $filter = CreativeDeskDashboardFilter::dateRange(
            $from,
            $to,
            apps: ['app:1', 'app:1', 'app:2'],
            types: ['Video'],
            statuses: ['creative:1'],
            divisionIds: ['1', 2, 1],
            editorIds: ['5', 5],
        );

        $array = $filter->toArray();

        $this->assertSame(CreativeDeskDashboardFilter::MODE_DATE_RANGE, $array['mode']);
        $this->assertNull($array['month']);
        $this->assertSame('2026-11-05', $array['date_from']);
        $this->assertSame('2026-11-20', $array['date_to']);
        $this->assertSame('2026-11-05T00:00:00+07:00', $array['start_at']);
        $this->assertSame('2026-11-20T23:59:59+07:00', $array['end_at']);
        $this->assertSame(['app:1', 'app:2'], $array['apps']);
        $this->assertSame(['Video'], $array['types']);
        $this->assertSame(['creative:1'], $array['statuses']);
        $this->assertSame([1, 2], $array['division_ids']);
        $this->assertSame([5], $array['editor_ids']);
    }
}
