<?php

namespace App\Services;

use App\Repositories\CreativeDeskDashboardRepository;
use App\Support\CreativeDeskDashboardFilter;

class CreativeDeskDashboardProductionQueueService
{
    private const PRODUCTION_GROUPS = [
        'script' => ['Script', 'Skrip'],
        'editing' => ['Shooting', 'Syuting', 'Editing'],
        'qc' => ['QC'],
        'revision' => ['Revision', 'Revisi'],
        'upload' => ['Ready', 'Upload'],
    ];

    public function __construct(private CreativeDeskDashboardRepository $repository) {}

    /**
     * Group active production statuses, retaining the legacy unpublished workflow until migration.
     *
     * @return array<string, mixed>
     */
    public function summary(CreativeDeskDashboardFilter $filter): array
    {
        $semantics = $this->repository->workflowOptionSemantics();

        $productionSemantics = $semantics[CreativeDeskDashboardFilter::OPTION_KEY_STATUS] ?? [];
        $postedIds = array_keys(array_filter($productionSemantics, fn ($value) => in_array($value, ['Posted', 'Tayang'], true)));

        $activeStatusIds = array_keys(array_filter(
            $productionSemantics,
            fn ($value) => in_array($value, array_merge(...array_values(self::PRODUCTION_GROUPS)), true),
        ));

        $query = $this->repository
            ->contentsQuery($filter, dateColumn: null)
            ->where(function ($query) use ($activeStatusIds) {
                $query->whereNull('contents.published_date');
                if ($activeStatusIds !== []) {
                    $query->orWhereIn('contents.creative_status', $activeStatusIds);
                }
            });

        if ($postedIds !== []) {
            $query->where(fn ($q) => $q->whereNull('contents.creative_status')->orWhereNotIn('contents.creative_status', $postedIds));
        }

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

        $result = [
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

        // New status masters own the workflow; legacy tuples remain supported until migration.
        if (array_intersect($productionSemantics, array_merge(...array_values(self::PRODUCTION_GROUPS))) !== []) {
            foreach ($result['groups'] as &$group) {
                $group['label'] = $group['key'] === 'editing' ? 'Editing' : self::PRODUCTION_GROUPS[$group['key']][0];
                $group['criteria'] = ['creative_semantic' => self::PRODUCTION_GROUPS[$group['key']]];
            }
            unset($group);
        }

        return $result;
    }

    /**
     * Mutually exclusive workflow stage mapping; inconsistent or unknown combinations return null (unmapped).
     */
    private function classify(?string $scriptSemantic, ?string $creativeSemantic, ?string $qcSemantic): ?string
    {
        foreach (self::PRODUCTION_GROUPS as $key => $values) {
            if (in_array($creativeSemantic, $values, true)) {
                return $key;
            }
        }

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
