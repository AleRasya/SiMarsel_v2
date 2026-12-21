<?php

namespace Tests\Support;

use App\Support\Period\PeriodCoverageSource;
use App\Support\TransactionAggregation\TransactionRecord;
use Carbon\CarbonImmutable;

/**
 * Completeness metadata fixture, with the same lookup scope as dashboard_snapshots.
 */
class InMemoryPeriodCoverage implements PeriodCoverageSource
{
    /** @var list<array{platform: string, dataset: string, date_from: string, date_to: string, cutoff_at: string, is_complete: bool}> */
    private array $records = [];

    /** Whether stored rows exist without coverage; fixtures default to no rows. */
    private bool $storedData = false;

    /**
     * @param  list<string>  $knownPlatforms  The platforms an empty selection stands for.
     */
    public function __construct(private readonly array $knownPlatforms = ['app-a']) {}

    public function record(
        string $dateFrom,
        string $dateTo,
        string $cutoffAt,
        string $platform = 'app-a',
        string $dataset = 'transactions',
        bool $isComplete = true,
    ): self {
        $this->records[] = [
            'platform' => $platform,
            'dataset' => $dataset,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'cutoff_at' => $cutoffAt,
            'is_complete' => $isComplete,
        ];

        return $this;
    }

    public function completeCutoffs(array $platforms, string $dataset, CarbonImmutable $dateFrom, CarbonImmutable $dateTo): array
    {
        $cutoffs = array_fill_keys($platforms === [] ? $this->knownPlatforms : $platforms, []);

        foreach ($this->records as $record) {
            if (array_key_exists($record['platform'], $cutoffs)
                && $record['is_complete']
                && $record['dataset'] === $dataset
                && $record['date_from'] === $dateFrom->toDateString()
                && $record['date_to'] === $dateTo->toDateString()) {
                $cutoffs[$record['platform']][] = CarbonImmutable::parse($record['cutoff_at'])->setTimezone(TransactionRecord::TIMEZONE);
            }
        }

        return $cutoffs;
    }

    public function hasData(array $platforms, string $dataset, CarbonImmutable $dateFrom, CarbonImmutable $dateTo): bool
    {
        return $this->storedData;
    }

    public function withData(bool $storedData = true): self
    {
        $this->storedData = $storedData;

        return $this;
    }

    public function dailyCoverage(array $platforms, string $dataset, CarbonImmutable $dateFrom, CarbonImmutable $dateTo): array
    {
        $coverage = array_fill_keys($platforms === [] ? $this->knownPlatforms : $platforms, []);

        foreach ($this->records as $record) {
            if (! array_key_exists($record['platform'], $coverage) || ! $record['is_complete'] || $record['dataset'] !== $dataset) {
                continue;
            }

            $cutoff = CarbonImmutable::parse($record['cutoff_at'])->setTimezone(TransactionRecord::TIMEZONE);
            $from = CarbonImmutable::parse($record['date_from'], TransactionRecord::TIMEZONE)->startOfDay();
            $to = CarbonImmutable::parse($record['date_to'], TransactionRecord::TIMEZONE)->startOfDay();

            for ($day = $from; $day->lte($to); $day = $day->addDay()) {
                if ($day->lt($dateFrom->startOfDay()) || $day->gt($dateTo->startOfDay()) || $cutoff->lte($day)) {
                    continue;
                }

                $coverage[$record['platform']][$day->toDateString()][] = $cutoff;
            }
        }

        return $coverage;
    }
}
