<?php

namespace App\Services;

use App\Repositories\CreativeDeskDashboardRepository;
use App\Support\CreativeDeskDashboardFilter;

class CreativeDeskDashboardProductionQueueService
{
    private const EXCLUDED_GROUP = '__excluded__';

    public function __construct(private CreativeDeskDashboardRepository $repository) {}

    /**
     * Group active non-Posted contents into Script, Editing, QC, Revision, and Ready without double-counting.
     * Contents in Posted status are excluded regardless of published_date.
     *
     * @return array<string, mixed>
     */
    public function summary(CreativeDeskDashboardFilter $filter): array
    {
        $semantics = $this->repository->workflowOptionSemantics();

        $query = $this->repository->applyNotPostedStatus(
            $this->repository->contentsQuery($filter, dateColumn: null),
        );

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
                    'label' => 'Script',
                    'count' => $counts['script'],
                    'criteria' => [
                        'creative_semantic' => ['Script'],
                    ],
                ],
                [
                    'key' => 'editing',
                    'label' => 'Editing',
                    'count' => $counts['editing'],
                    'criteria' => [
                        'creative_semantic' => ['Execution', 'Editing'],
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
                    'label' => 'Revision',
                    'count' => $counts['revision'],
                    'criteria' => [
                        'creative_semantic' => ['Revision'],
                    ],
                ],
                [
                    'key' => 'upload',
                    'label' => 'Ready',
                    'count' => $counts['upload'],
                    'criteria' => [
                        'creative_semantic' => ['Ready'],
                    ],
                ],
            ],
        ];
    }

    /**
     * Mutually exclusive stage mapping by creative_status semantic; Posted is excluded, unknown returns null (unmapped).
     */
    private function classify(?string $creativeSemantic): ?string
    {
        return match ($creativeSemantic) {
            'Script' => 'script',
            'Execution', 'Editing' => 'editing',
            'QC' => 'qc',
            'Revision' => 'revision',
            'Ready' => 'upload',
            'Posted' => self::EXCLUDED_GROUP,
            default => null,
        };
    }
}
