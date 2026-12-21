<?php

namespace App\Support;

use App\Models\Division;
use Carbon\CarbonImmutable;

/**
 * Normalized CreativeDesk Dashboard filter shared by every dashboard query and response.
 */
final class CreativeDeskDashboardFilter
{
    public const TIMEZONE = 'Asia/Jakarta';

    public const MODE_CURRENT_MONTH = 'current_month';

    public const MODE_MONTH = 'month';

    public const MODE_DATE_RANGE = 'date_range';

    public const OPTION_KEY_APP = 'app';

    public const OPTION_KEY_STATUS = 'creative';

    public const OPTION_KEY_TALENT = 'talentName';

    public const OPTION_KEY_TALENT_STATUS = 'talent';

    public const KPI_TYPE_MARKETING = 'marketing';

    public const KPI_TYPE_CREATIVE = 'creative';

    /**
     * @var list<string>
     */
    public const KPI_TYPES = [
        self::KPI_TYPE_MARKETING,
        self::KPI_TYPE_CREATIVE,
    ];

    public const STATUS_UI_LABEL = 'Status Produksi';

    /**
     * @var list<string>
     */
    public const CONTENT_TYPES = ['Video', 'Carousel', 'Singlepost'];

    /**
     * @param  list<string>  $apps  options.id values with key=app; empty means all apps.
     * @param  list<string>  $types  contents.type values; empty means all types.
     * @param  list<string>  $statuses  options.id values with key=creative; empty means all statuses.
     * @param  list<int>  $divisionIds  divisions.id values; empty means all divisions.
     * @param  list<int>  $picIds  accounts.id values; empty means all PIC Produksi accounts.
     * @param  list<int>  $platformIds  platforms.id values; empty means all platforms.
     */
    private function __construct(
        public readonly string $mode,
        public readonly CarbonImmutable $startAt,
        public readonly CarbonImmutable $endAt,
        public readonly ?string $month,
        public readonly array $apps,
        public readonly array $types,
        public readonly array $statuses,
        public readonly array $divisionIds,
        public readonly array $picIds,
        public readonly array $platformIds = [],
    ) {}

    /**
     * Default dashboard period: the full current calendar month in Asia/Jakarta.
     *
     * @param  list<string>  $apps
     * @param  list<string>  $types
     * @param  list<string>  $statuses
     * @param  list<int>  $divisionIds
     * @param  list<int>  $picIds
     */
    public static function currentMonth(
        array $apps = [],
        array $types = [],
        array $statuses = [],
        array $divisionIds = [],
        array $picIds = [],
        ?CarbonImmutable $now = null,
    ): self {
        $today = ($now ?? CarbonImmutable::now(self::TIMEZONE))->setTimezone(self::TIMEZONE);
        $startAt = $today->startOfMonth()->startOfDay();
        $endAt = $today->endOfMonth()->setTime(23, 59, 59);

        return new self(
            self::MODE_CURRENT_MONTH,
            $startAt,
            $endAt,
            $startAt->format('Y-m'),
            self::normalizeStrings($apps),
            self::normalizeStrings($types),
            self::normalizeStrings($statuses),
            self::normalizeInts($divisionIds),
            self::normalizeInts($picIds),
        );
    }

    /**
     * One full calendar month (YYYY-MM) in Asia/Jakarta.
     *
     * @param  list<string>  $apps
     * @param  list<string>  $types
     * @param  list<string>  $statuses
     * @param  list<int>  $divisionIds
     * @param  list<int>  $picIds
     */
    public static function month(
        string $month,
        array $apps = [],
        array $types = [],
        array $statuses = [],
        array $divisionIds = [],
        array $picIds = [],
    ): self {
        $startAt = CarbonImmutable::createFromFormat('!Y-m', $month, self::TIMEZONE)
            ->startOfMonth()
            ->startOfDay();
        $endAt = $startAt->endOfMonth()->setTime(23, 59, 59);

        return new self(
            self::MODE_MONTH,
            $startAt,
            $endAt,
            $startAt->format('Y-m'),
            self::normalizeStrings($apps),
            self::normalizeStrings($types),
            self::normalizeStrings($statuses),
            self::normalizeInts($divisionIds),
            self::normalizeInts($picIds),
        );
    }

    /**
     * Inclusive custom date range in Asia/Jakarta (00:00:00 to 23:59:59).
     *
     * @param  list<string>  $apps
     * @param  list<string>  $types
     * @param  list<string>  $statuses
     * @param  list<int>  $divisionIds
     * @param  list<int>  $picIds
     */
    public static function dateRange(
        CarbonImmutable $from,
        CarbonImmutable $to,
        array $apps = [],
        array $types = [],
        array $statuses = [],
        array $divisionIds = [],
        array $picIds = [],
    ): self {
        $startAt = $from->setTimezone(self::TIMEZONE)->startOfDay();
        $endAt = $to->setTimezone(self::TIMEZONE)->setTime(23, 59, 59);

        return new self(
            self::MODE_DATE_RANGE,
            $startAt,
            $endAt,
            null,
            self::normalizeStrings($apps),
            self::normalizeStrings($types),
            self::normalizeStrings($statuses),
            self::normalizeInts($divisionIds),
            self::normalizeInts($picIds),
        );
    }

    public function dateFrom(): string
    {
        return $this->startAt->toDateString();
    }

    public function dateTo(): string
    {
        return $this->endAt->toDateString();
    }

    public function startAtString(): string
    {
        return $this->startAt->format('Y-m-d H:i:s');
    }

    public function endAtString(): string
    {
        return $this->endAt->format('Y-m-d H:i:s');
    }

    /**
     * Exclusive upper date bound for DATE columns; null when the range already ends on 9999-12-31.
     */
    public function nextDayDateString(): ?string
    {
        $nextDay = $this->endAt->startOfDay()->addDay();

        return $nextDay->year <= 9999 ? $nextDay->toDateString() : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function periodToArray(): array
    {
        return [
            'mode' => $this->mode,
            'timezone' => self::TIMEZONE,
            'month' => $this->month,
            'date_from' => $this->dateFrom(),
            'date_to' => $this->dateTo(),
            'start_at' => $this->startAt->toIso8601String(),
            'end_at' => $this->endAt->toIso8601String(),
        ];
    }

    /**
     * @param  list<int>  $platformIds
     */
    public function withPlatformIds(array $platformIds): self
    {
        return new self(
            $this->mode,
            $this->startAt,
            $this->endAt,
            $this->month,
            $this->apps,
            $this->types,
            $this->statuses,
            $this->divisionIds,
            $this->picIds,
            self::normalizeInts($platformIds),
        );
    }

    /**
     * The normalized active filter block returned in dashboard responses.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            ...$this->periodToArray(),
            'apps' => $this->apps,
            'types' => $this->types,
            'statuses' => $this->statuses,
            'division_ids' => $this->divisionIds,
            'pic_ids' => $this->picIds,
        ];

        if ($this->platformIds !== []) {
            $data['platform_ids'] = $this->platformIds;
        }

        return $data;
    }

    public static function isMarketingDivision(?string $codeDivision): bool
    {
        return strtoupper(trim((string) $codeDivision)) === Division::CODE_MARKETING;
    }

    public static function isCreativeDivision(?string $codeDivision): bool
    {
        return strtoupper(trim((string) $codeDivision)) === Division::CODE_CREATIVE;
    }

    /**
     * @param  array<int, mixed>  $values
     * @return list<string>
     */
    private static function normalizeStrings(array $values): array
    {
        return array_values(array_unique(array_map('strval', $values)));
    }

    /**
     * @param  array<int, mixed>  $values
     * @return list<int>
     */
    private static function normalizeInts(array $values): array
    {
        return array_values(array_unique(array_map('intval', $values)));
    }
}
