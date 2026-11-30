<?php

namespace App\Services;

use App\Enums\DashboardDataset;
use App\Models\DashboardSnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use InvalidArgumentException;

/**
 * Called only after the Markaz transaction sync for this platform and cutoff is complete.
 * The sync caller owns completeness verification. A recorded hour is never rewritten after reconciliation.
 */
class PaymentMethodSnapshotRecorder
{
    public function __construct(private PaymentMethodComparisonService $comparison) {}

    public function recordCompleteDay(int $platformId, CarbonImmutable $day, CarbonImmutable $cutoffAt): DashboardSnapshot
    {
        $day = $day->setTimezone('Asia/Jakarta')->startOfDay();
        $cutoffAt = $cutoffAt->setTimezone('Asia/Jakarta');

        if (! $cutoffAt->isSameDay($day)) {
            throw new InvalidArgumentException('The payment-method snapshot cutoff must be on its recorded day.');
        }

        $identity = [
            'platform_id' => $platformId,
            'dataset' => DashboardDataset::PaymentMethods->value,
            'date_from' => $day->toDateString(),
            'date_to' => $day->toDateString(),
            'cutoff_at' => $cutoffAt->format('Y-m-d H:i:s'),
        ];

        $existing = DashboardSnapshot::query()
            ->where('platform_id', $platformId)
            ->where('dataset', DashboardDataset::PaymentMethods->value)
            ->whereDate('date_from', $day->toDateString())
            ->whereDate('date_to', $day->toDateString())
            ->where('cutoff_at', $identity['cutoff_at'])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return DashboardSnapshot::query()->create([
                ...$identity,
                'is_complete' => true,
                // Match the transaction publisher: the cycle labels collection time, while the payload
                // includes the complete observed day after the successful sync unit.
                'payload' => ['methods' => $this->comparison->captureDay($platformId, $day, $day->addDay())],
                'recorded_at' => CarbonImmutable::now('Asia/Jakarta'),
            ]);
        } catch (QueryException $exception) {
            // A concurrent retry may have inserted this immutable hour first.
            return DashboardSnapshot::query()
                ->where('platform_id', $platformId)
                ->where('dataset', DashboardDataset::PaymentMethods->value)
                ->whereDate('date_from', $day->toDateString())
                ->whereDate('date_to', $day->toDateString())
                ->where('cutoff_at', $identity['cutoff_at'])
                ->first() ?? throw $exception;
        }
    }
}
