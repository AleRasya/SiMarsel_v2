<?php

namespace App\Services;

use App\Repositories\CreativeDeskDashboardRepository;
use App\Support\CreativeDeskDashboardFilter;

class CreativeDeskDashboardProductionQueueService
{
    public function __construct(private CreativeDeskDashboardRepository $repository) {}

    /**
     * Group active unpublished contents into Skrip, Editing, QC, Revisi, and Upload without double-counting.
     *
     * @return array<string, mixed>
     */
    public function summary(CreativeDeskDashboardFilter $filter): array
    {
        $semantics = $this->repository->workflowOptionSemantics();

        $query = $this->repository
            ->contentsQuery($filter, dateColumn: null)
            ->whereNull('contents.published_date');

        // Group by workflow status tuple in SQL so unique content IDs are counted once without joining options/events.
        $buckets = $this->repository
            ->applyUploadDatePeriodWithCreatedFallback($query, $filter)
            ->select(['contents.script_status', 'contents.creative_status', 'contents.qc_status'])
            ->selectRaw('COUNT(DISTINCT contents.id) as total')
            ->groupBy('contents.script_status', 'contents.creative_status', 'contents.qc_status')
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
            $scriptSemantic = $semantics[CreativeDeskDashboardFilter::OPTION_KEY_SCRIPT][(string) $bucket->script_status] ?? null;
            $creativeSemantic = $semantics[CreativeDeskDashboardFilter::OPTION_KEY_STATUS][(string) $bucket->creative_status] ?? null;
            $qcSemantic = $semantics[CreativeDeskDashboardFilter::OPTION_KEY_QC][(string) $bucket->qc_status] ?? null;

            $groupKey = $this->classify($scriptSemantic, $creativeSemantic, $qcSemantic);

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
                        'script_semantic' => 'Draft',
                        'creative_semantic' => ['Belum'],
                        'qc_semantic' => '',
                    ],
                ],
                [
                    'key' => 'editing',
                    'label' => 'Editing',
                    'count' => $counts['editing'],
                    'criteria' => [
                        'script_semantic' => 'Ready',
                        'creative_semantic' => ['Belum'],
                        'qc_semantic' => '',
                    ],
                ],
                [
                    'key' => 'qc',
                    'label' => 'QC',
                    'count' => $counts['qc'],
                    'criteria' => [
                        'script_semantic' => 'Ready',
                        'creative_semantic' => ['Done'],
                        'qc_semantic' => '',
                    ],
                ],
                [
                    'key' => 'revision',
                    'label' => 'Revisi',
                    'count' => $counts['revision'],
                    'criteria' => [
                        'script_semantic' => 'Ready',
                        'creative_semantic' => ['Belum', 'Done'],
                        'qc_semantic' => 'Revisi',
                    ],
                ],
                [
                    'key' => 'upload',
                    'label' => 'Upload',
                    'count' => $counts['upload'],
                    'criteria' => [
                        'script_semantic' => 'Ready',
                        'creative_semantic' => ['Done'],
                        'qc_semantic' => 'Done',
                    ],
                ],
            ],
        ];
    }

    /**
     * Mutually exclusive workflow stage mapping; inconsistent or unknown combinations return null (unmapped).
     */
    private function classify(?string $scriptSemantic, ?string $creativeSemantic, ?string $qcSemantic): ?string
    {
        if ($scriptSemantic === 'Ready' && $qcSemantic === 'Revisi' && in_array($creativeSemantic, ['Belum', 'Done'], true)) {
            return 'revision';
        }

        if ($scriptSemantic === 'Ready' && $creativeSemantic === 'Done' && $qcSemantic === 'Done') {
            return 'upload';
        }

        if ($scriptSemantic === 'Ready' && $creativeSemantic === 'Done' && $qcSemantic === '') {
            return 'qc';
        }

        if ($scriptSemantic === 'Ready' && $creativeSemantic === 'Belum' && $qcSemantic === '') {
            return 'editing';
        }

        if ($scriptSemantic === 'Draft' && $creativeSemantic === 'Belum' && $qcSemantic === '') {
            return 'script';
        }

        return null;
    }
}
