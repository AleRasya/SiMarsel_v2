<?php

namespace App\Services;

use App\Repositories\CreativeDeskDashboardRepository;
use App\Support\CreativeDeskDashboardFilter;

class CreativeDeskDashboardProductionQueueService
{
    private const EXCLUDED_GROUP = '__excluded__';

    public function __construct(private CreativeDeskDashboardRepository $repository) {}

    /**
     * Group active unpublished contents into Skrip, Editing, QC, Revisi, and Upload without double-counting.
     * Contents already in Tayang status are excluded from the queue.
     *
     * @return array<string, mixed>
     */
    public function summary(CreativeDeskDashboardFilter $filter): array
    {
        $semantics = $this->repository->workflowOptionSemantics();

        $query = $this->repository
            ->contentsQuery($filter, dateColumn: null)
            ->whereNull('contents.published_date');

        // Group by creative_status in SQL so unique content IDs are counted once without joining options/events.
        $buckets = $this->repository
            ->applyUploadDatePeriodWithCreatedFallback($query, $filter)
            ->select(['contents.creative_status'])
            ->selectRaw('COUNT(DISTINCT contents.id) as total')
            ->groupBy('contents.creative_status')
            ->get();

        $counts = [
            'script' => 0,
            'editing' => 0,
            'qc' => 0,
            'revision' => 0,
            'upload' => 0,
        ];
        $unmappedCount = 0;

        foreach ($buckets as $bucket) {
            $rowTotal = (int) $bucket->total;
            $creativeSemantic = $semantics[CreativeDeskDashboardFilter::OPTION_KEY_STATUS][(string) $bucket->creative_status] ?? null;

            $groupKey = $this->classify($creativeSemantic);

            if ($groupKey === self::EXCLUDED_GROUP) {
                continue;
            }

            if ($groupKey === null) {
                $unmappedCount += $rowTotal;

                continue;
            }

            $counts[$groupKey] += $rowTotal;
        }

        $mappedTotal = array_sum($counts);

        return [
            'filter' => $filter->toArray(),
            'date_basis' => 'upload_date',
            'date_basis_fallback' => 'created_date',
            'total' => $mappedTotal + $unmappedCount,
            'mapped_total' => $mappedTotal,
            'unmapped_count' => $unmappedCount,
            'groups' => [
                [
                    'key' => 'script',
                    'label' => 'Skrip',
                    'count' => $counts['script'],
                    'criteria' => [
                        'creative_semantic' => ['Skrip'],
                    ],
                ],
                [
                    'key' => 'editing',
                    'label' => 'Editing',
                    'count' => $counts['editing'],
                    'criteria' => [
                        'creative_semantic' => ['Syuting', 'Editing'],
                    ],
                ],
                [
                    'key' => 'qc',
                    'label' => 'QC',
                    'count' => $counts['qc'],
                    'criteria' => [
                        'creative_semantic' => ['QC'],
                    ],
                ],
                [
                    'key' => 'revision',
                    'label' => 'Revisi',
                    'count' => $counts['revision'],
                    'criteria' => [
                        'creative_semantic' => ['Revisi'],
                    ],
                ],
                [
                    'key' => 'upload',
                    'label' => 'Upload',
                    'count' => $counts['upload'],
                    'criteria' => [
                        'creative_semantic' => ['Upload'],
                    ],
                ],
            ],
        ];
    }

    /**
     * Mutually exclusive stage mapping by creative_status semantic; Tayang is excluded, unknown returns null (unmapped).
     */
    private function classify(?string $creativeSemantic): ?string
    {
        return match ($creativeSemantic) {
            'Skrip' => 'script',
            'Syuting', 'Editing' => 'editing',
            'QC' => 'qc',
            'Revisi' => 'revision',
            'Upload' => 'upload',
            'Tayang' => self::EXCLUDED_GROUP,
            default => null,
        };
    }
}
