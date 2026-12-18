<?php

namespace App\Support\Period;

use Carbon\CarbonImmutable;

/**
 * Completeness metadata read by the period resolver.
 */
interface PeriodCoverageSource
{
    /**
     * The cutoffs of the complete records for exactly this dataset and inclusive date range.
     * Returns one entry per selected platform, with an empty list when a platform has no complete record.
     *
     * @param  list<string>  $platforms  Platform slugs; empty means every platform.
     * @return array<string, list<CarbonImmutable>>
     */
    public function completeCutoffs(array $platforms, string $dataset, CarbonImmutable $dateFrom, CarbonImmutable $dateTo): array;

    /**
     * Complete snapshots kept per single day inside the inclusive range, keyed by platform slug then WIB date.
     * A daily snapshot is the record of date_from = date_to; a range snapshot is never split into days here.
     *
     * @param  list<string>  $platforms  Platform slugs; empty means every platform.
     * @return array<string, array<string, list<CarbonImmutable>>> platform => Y-m-d => cutoffs; every platform key exists
     */
    public function dailyCoverage(array $platforms, string $dataset, CarbonImmutable $dateFrom, CarbonImmutable $dateTo): array;
}
