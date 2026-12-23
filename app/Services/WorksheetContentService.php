<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Content;
use App\Models\Option;
use App\Repositories\CreativeDeskDashboardRepository;
use App\Support\CreativeDeskDashboardFilter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorksheetContentService
{
    /**
     * @var list<string>
     */
    private const UPDATABLE_FIELDS = [
        'title',
        'platform_id',
        'type_no',
        'created_date',
        'production_start_date',
        'priority',
        'notes',
        'sheet',
    ];

    /**
     * Required Status Produksi semantic for newly created contents.
     */
    private const INITIAL_PRODUCTION_STATUS_SEMANTIC = 'Script';

    private const TYPE_NO_ATTEMPTS = 3;

    /** Worksheet-only deadline filter value: contents that have no deadline (upload_date) yet. */
    public const DEADLINE_NONE = 'none';

    public function __construct(
        private ContentWorkflowService $workflowService,
        private CreativeDeskDashboardRepository $dashboardRepository,
        private CreativeDeskDashboardDeadlineService $deadlineService,
        private CreativeDeskDashboardProductionQueueService $queueService,
    ) {}

    /**
     * Paginated list of active (non-archived) Worksheet contents using the shared SAV-16 filter contract.
     * Period defaults to contents.created_date. A Dashboard deadline link filters contents.upload_date of non-Posted
     * contents and a queue_group link follows the Production Queue grouping, so Worksheet matches the indicator counts.
     * A pic_metric link follows the PIC contribution definitions instead and includes archived contents.
     *
     * @param  array{0: ?string, 1: ?string}  $deadlinePeriod
     * @return LengthAwarePaginator<int, Content>
     */
    public function list(
        CreativeDeskDashboardFilter $filter,
        int $perPage,
        ?string $deadline = null,
        ?string $queueGroup = null,
        array $deadlinePeriod = [null, null],
        ?string $picMetric = null,
        ?string $search = null,
        ?int $assigneeId = null,
    ): LengthAwarePaginator {
        return $this->buildFilteredQuery($filter, $deadline, $queueGroup, $deadlinePeriod, $picMetric, $search, $assigneeId)
            ->withWorksheetRelations()
            ->with(['pic.division', 'picDivision'])
            ->orderByDesc('contents.created_date')
            ->orderByDesc('contents.id')
            ->paginate($perPage);
    }

    /**
     * Aggregate summary counts across all filtered Worksheet rows using the same filter branches as list().
     *
     * @param  array{0: ?string, 1: ?string}  $deadlinePeriod
     * @return array<string, mixed>
     */
    public function summarize(
        CreativeDeskDashboardFilter $filter,
        ?string $deadline = null,
        ?string $queueGroup = null,
        array $deadlinePeriod = [null, null],
        ?string $picMetric = null,
        ?string $search = null,
        ?int $assigneeId = null,
    ): array {
        [, $overdueTo] = $this->deadlineService->categoryRange('overdue');

        $rows = $this->buildFilteredQuery($filter, $deadline, $queueGroup, $deadlinePeriod, $picMetric, $search, $assigneeId)
            ->toBase()
            ->leftJoin('options as production_options', function ($join): void {
                $join->on('production_options.id', '=', 'contents.production_status')
                    ->where('production_options.key', '=', CreativeDeskDashboardFilter::OPTION_KEY_STATUS);
            })
            ->leftJoin('options as talent_options', function ($join): void {
                $join->on('talent_options.id', '=', 'contents.talent_status')
                    ->where('talent_options.key', '=', CreativeDeskDashboardFilter::OPTION_KEY_TALENT_STATUS);
            })
            ->selectRaw(
                'contents.type, '
                .'production_options.id as production_status_id, '
                .'production_options.semantic as production_semantic, '
                .'talent_options.id as talent_status_id, '
                .'COUNT(*) as row_count, '
                .'COALESCE(SUM(CASE WHEN contents.upload_date IS NOT NULL AND contents.upload_date <= ? THEN 1 ELSE 0 END), 0) as overdue_candidate_count, '
                .'COALESCE(SUM(CASE WHEN contents.upload_date IS NULL THEN 1 ELSE 0 END), 0) as no_deadline_candidate_count',
                [$overdueTo],
            )
            ->groupBy('contents.type', 'production_options.id', 'production_options.semantic', 'talent_options.id')
            ->get();

        $total = 0;
        $byType = array_fill_keys(CreativeDeskDashboardFilter::CONTENT_TYPES, 0);
        $productionCounts = [];
        $talentCounts = [];
        $talentUnassigned = 0;
        $inProgress = 0;
        $revision = 0;
        $posted = 0;
        $overdue = 0;
        $noDeadline = 0;

        foreach ($rows as $row) {
            $count = (int) $row->row_count;
            $type = (string) $row->type;
            $productionStatusId = $row->production_status_id !== null ? (string) $row->production_status_id : null;
            $semantic = $row->production_semantic !== null ? (string) $row->production_semantic : '';
            $talentStatusId = $row->talent_status_id !== null ? (string) $row->talent_status_id : null;

            $total += $count;

            if (array_key_exists($type, $byType)) {
                $byType[$type] += $count;
            }

            if ($productionStatusId !== null) {
                $productionCounts[$productionStatusId] = ($productionCounts[$productionStatusId] ?? 0) + $count;
            }

            if ($talentStatusId === null) {
                $talentUnassigned += $count;
            } else {
                $talentCounts[$talentStatusId] = ($talentCounts[$talentStatusId] ?? 0) + $count;
            }

            if ($semantic === 'Posted') {
                $posted += $count;
            } elseif ($semantic === 'Revision') {
                $revision += $count;
            } else {
                $inProgress += $count;
            }

            if ($semantic !== 'Posted') {
                $overdue += (int) $row->overdue_candidate_count;
                $noDeadline += (int) $row->no_deadline_candidate_count;
            }
        }

        $options = Option::query()
            ->whereIn('key', [
                CreativeDeskDashboardFilter::OPTION_KEY_STATUS,
                CreativeDeskDashboardFilter::OPTION_KEY_TALENT_STATUS,
            ])
            ->orderBy('sort')
            ->orderBy('id')
            ->get(['id', 'key', 'label', 'semantic', 'archived']);

        $byProductionStatus = [];
        $byTalentStatus = [];

        foreach ($options as $option) {
            $id = (string) $option->id;
            $isProduction = $option->key === CreativeDeskDashboardFilter::OPTION_KEY_STATUS;
            $count = $isProduction ? ($productionCounts[$id] ?? 0) : ($talentCounts[$id] ?? 0);

            if ($option->archived && $count === 0) {
                continue;
            }

            $item = [
                'id' => $id,
                'label' => (string) $option->label,
                'semantic' => (string) $option->semantic,
                'count' => $count,
            ];

            if ($isProduction) {
                $byProductionStatus[] = $item;
            } else {
                $byTalentStatus[] = $item;
            }
        }

        return [
            'total' => $total,
            'by_type' => $byType,
            'by_production_status' => $byProductionStatus,
            'in_progress' => $inProgress,
            'revision' => $revision,
            'posted' => $posted,
            'by_talent_status' => $byTalentStatus,
            'talent_unassigned' => $talentUnassigned,
            'overdue' => $overdue,
            'no_deadline' => $noDeadline,
        ];
    }

    /**
     * Date column basis reported in Worksheet meta. Contents without a deadline keep created_date.
     */
    public function dateBasis(?string $deadline, ?string $queueGroup, ?string $picMetric): string
    {
        return match (true) {
            $picMetric === 'assigned' => 'assignment_date',
            ($deadline !== null && $deadline !== self::DEADLINE_NONE) || $queueGroup !== null || $picMetric === 'completed' => 'upload_date',
            default => 'created_date',
        };
    }

    /**
     * Filtered base query shared by list() and summarize() without eager loading or ordering.
     *
     * @param  array{0: ?string, 1: ?string}  $deadlinePeriod
     * @return Builder<Content>
     */
    private function buildFilteredQuery(
        CreativeDeskDashboardFilter $filter,
        ?string $deadline = null,
        ?string $queueGroup = null,
        array $deadlinePeriod = [null, null],
        ?string $picMetric = null,
        ?string $search = null,
        ?int $assigneeId = null,
    ): Builder {
        $query = Content::query()
            ->when($picMetric === null, fn (Builder $q) => $q->where('contents.archived', false));

        if ($picMetric !== null) {
            $this->applyPicMetricLink($query, $filter, $picMetric);
        } elseif ($deadline === self::DEADLINE_NONE) {
            $this->applyWithoutDeadline($query, $filter);
        } elseif ($deadline !== null) {
            $this->applyDeadlineLink($query, $deadline, $deadlinePeriod);
        } elseif ($queueGroup !== null) {
            $query->whereIn('contents.production_status', $this->queueService->statusOptionIdsForGroup($queueGroup));
            $this->dashboardRepository->applyUploadDatePeriodWithCreatedFallback($query->getQuery(), $filter);
        } else {
            $this->applyCreatedDatePeriod($query, $filter);
        }

        $query
            ->when($assigneeId !== null, fn (Builder $q) => $q->where(fn (Builder $mine) => $mine
                ->where('contents.marketing_user_id', $assigneeId)
                ->orWhere('contents.pic_account_id', $assigneeId)))
            ->when($search !== null, fn (Builder $q) => $q->whereRaw(
                "contents.title LIKE ? ESCAPE '!'",
                ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%'],
            ));

        $this->dashboardRepository->applyContentPlatformFilter($query->getQuery(), $filter);

        return $query
            ->when($filter->types !== [], fn (Builder $q) => $q->whereIn('contents.type', $filter->types))
            ->when($filter->statuses !== [], fn (Builder $q) => $q->whereIn('contents.production_status', $filter->statuses))
            ->when($filter->picIds !== [] && $picMetric !== 'assigned', fn (Builder $q) => $q->whereIn('contents.pic_account_id', $filter->picIds))
            ->when($filter->divisionIds !== [], fn (Builder $q) => $q->whereIn('contents.pic_division_id', $filter->divisionIds));
    }

    /**
     * Period on contents.created_date, half-open [dateFrom, nextDay) (uses contents_created_date_index).
     *
     * @param  Builder<Content>  $query
     */
    private function applyCreatedDatePeriod(Builder $query, CreativeDeskDashboardFilter $filter): void
    {
        $query->where('contents.created_date', '>=', $filter->dateFrom());

        $nextDay = $filter->nextDayDateString();
        if ($nextDay !== null) {
            $query->where('contents.created_date', '<', $nextDay);
        }
    }

    /**
     * Non-Posted contents that have no deadline yet. They have no upload_date to filter on, so the period is created_date.
     *
     * @param  Builder<Content>  $query
     */
    private function applyWithoutDeadline(Builder $query, CreativeDeskDashboardFilter $filter): void
    {
        $query->whereNull('contents.upload_date');
        $this->dashboardRepository->applyNotPostedStatus($query->getQuery());
        $this->applyCreatedDatePeriod($query, $filter);
    }

    /**
     * Category range from the Dashboard deadline service, narrowed by an explicit period, over non-Posted contents.
     *
     * @param  Builder<Content>  $query
     * @param  array{0: ?string, 1: ?string}  $period
     */
    private function applyDeadlineLink(Builder $query, string $deadline, array $period): void
    {
        [$categoryFrom, $categoryTo] = $this->deadlineService->categoryRange($deadline);
        $from = collect([$categoryFrom, $period[0]])->filter()->max();
        $to = collect([$categoryTo, $period[1]])->filter()->min();

        $query->whereNotNull('contents.upload_date')
            ->when($from !== null, fn (Builder $q) => $q->where('contents.upload_date', '>=', $from))
            ->when($to !== null, fn (Builder $q) => $q->where('contents.upload_date', '<=', $to));

        $this->dashboardRepository->applyNotPostedStatus($query->getQuery());
    }

    /**
     * PIC contribution drilldown, same definitions as CreativeDeskDashboardPicContributionService:
     * assigned matches assignment events in the period regardless of the current PIC, completed matches
     * currently Posted contents by upload_date. Archived contents stay in for both metrics.
     *
     * @param  Builder<Content>  $query
     */
    private function applyPicMetricLink(Builder $query, CreativeDeskDashboardFilter $filter, string $picMetric): void
    {
        if ($picMetric === 'assigned') {
            $query->whereExists(fn ($q) => $q->selectRaw('1')
                ->from('events')
                ->whereColumn('events.content_id', 'contents.id')
                ->where('events.field', 'pic_account_id')
                ->whereNotNull('events.to_value')
                ->whereBetween('events.at', [$filter->startAtString(), $filter->endAtString()])
                ->when($filter->picIds !== [], fn ($w) => $w->whereIn('events.to_value', array_map('strval', $filter->picIds))));

            return;
        }

        $query->whereIn('contents.production_status', $this->dashboardRepository->postedStatusOptionIds())
            ->whereNotNull('contents.pic_account_id')
            ->whereNotNull('contents.pic_division_id')
            ->where('contents.upload_date', '>=', $filter->dateFrom())
            ->when($filter->nextDayDateString() !== null, fn (Builder $q) => $q->where('contents.upload_date', '<', $filter->nextDayDateString()));
    }

    /**
     * Load full Worksheet detail including active/archived status and existing workflow histories.
     */
    public function show(Content $content): Content
    {
        $content->load([
            'platform',
            'talentStatusOption',
            'talentNameOption',
            'productionStatusOption',
            'marketingUser',
            'pic.division',
            'picDivision',
            'publisher',
        ]);

        return $this->workflowService->show($content);
    }

    /**
     * Create a new Worksheet content. Missing initial statuses default by master semantic, the PIC and the optional
     * first deadline are stored in the same transaction, and a missing type_no takes the next number of its type.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, Account $actor): Content
    {
        $autoNumber = ! isset($data['type_no']);

        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn (): Content => $this->insertContent($data, $actor));
            } catch (UniqueConstraintViolationException) {
                // Concurrent Create took the same (type, type_no); retry only when the number was auto-assigned.
                if ($autoNumber && $attempt < self::TYPE_NO_ATTEMPTS) {
                    continue;
                }

                throw ValidationException::withMessages([
                    'type_no' => ['Nomor konten sudah digunakan pada tipe yang sama.'],
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function insertContent(array $data, Account $actor): Content
    {
        $type = (string) $data['type'];

        $productionStatus = $this->initialOptionId('creative', 'production_status', $data['production_status'] ?? null, 'Script');
        $creativeSemantic = $this->assertInitialProductionStatusAllowed($productionStatus);

        $attributes = [
            'title' => trim((string) $data['title']),
            'platform_id' => (int) $data['platform_id'],
            'type' => $type,
            'type_no' => $data['type_no'] ?? ((int) Content::query()->where('type', $type)->max('type_no') + 1),
            'created_date' => $data['created_date']
                ?? CarbonImmutable::now(CreativeDeskDashboardFilter::TIMEZONE)->toDateString(),
            'production_start_date' => $data['production_start_date'] ?? null,
            'production_status' => $productionStatus,
            'pic_account_id' => (int) $data['pic_account_id'],
            'pic_division_id' => (int) $data['pic_division_id'],
            'marketing_user_id' => (int) $data['marketing_user_id'],
            'priority' => $data['priority'] ?? 'priority:1',
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : null,
            'sheet' => array_key_exists('sheet', $data) ? $data['sheet'] : null,
            'archived' => false,
            'revision' => 1,
        ];

        $content = new Content($attributes);
        $this->workflowService->syncScriptReadyAt($content, $creativeSemantic);
        $content->save();

        $this->workflowService->recordPicAssignment($content, null, $content->pic_account_id, $actor);
        $this->workflowService->recordChange($content, 'marketing_user_id', null, $content->marketing_user_id, $actor);

        if (isset($data['upload_date'])) {
            $this->workflowService->updateDeadline($content, (string) $data['upload_date'], null, $actor, false);
        }

        app(NotificationService::class)->send([$content->pic_account_id, $content->marketing_user_id], 'content.assigned', [
            'title' => 'Konten ditugaskan', 'severity' => 'action', 'action_url' => '/creative-desk/create-konten?content='.$content->id,
            'subject' => ['type' => 'content', 'id' => $content->id, 'label' => $content->title, 'platform_name' => $content->platform?->name],
        ], $actor);

        return $this->show($content->fresh());
    }

    /**
     * The client value when sent, otherwise the first active master option (optionally of a semantic) of the key.
     */
    private function initialOptionId(string $key, string $field, ?string $given, ?string $semantic = null): string
    {
        if ($given !== null && $given !== '') {
            return $given;
        }

        $id = Option::query()
            ->forKey($key)
            ->active()
            ->when($semantic !== null, fn (Builder $q) => $q->where('semantic', $semantic))
            ->value('id');

        if ($id === null) {
            throw ValidationException::withMessages([
                $field => ['Status awal belum tersedia di master. Hubungi admin.'],
            ]);
        }

        return (string) $id;
    }

    /**
     * Partially update only fields included in the validated payload; archived contents are read-only.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Content $content, array $data, Account $actor): Content
    {
        return DB::transaction(function () use ($content, $data, $actor): Content {
            $locked = Content::query()->lockForUpdate()->findOrFail($content->id);

            if ($locked->archived) {
                throw ValidationException::withMessages([
                    'content' => ['Konten sudah diarsipkan dan tidak dapat diubah.'],
                ]);
            }

            $this->workflowService->assertWorksOn($actor, $locked);

            $updates = array_intersect_key($data, array_flip(self::UPDATABLE_FIELDS));

            if (array_key_exists('title', $updates)) {
                $updates['title'] = trim((string) $updates['title']);
            }

            if ($updates !== []) {
                $before = $this->historyValues($locked);
                $locked->forceFill($updates)->save();
                $this->recordContentChanges($locked, $before, $this->historyValues($locked), $actor);
            }

            return $this->show($locked->fresh());
        });
    }

    /**
     * @param  array<string, array{0: string, 1: ?string}>  $before
     * @param  array<string, array{0: string, 1: ?string}>  $after
     */
    private function recordContentChanges(Content $content, array $before, array $after, Account $actor): void
    {
        foreach (array_keys($before + $after) as $key) {
            $field = ($after[$key] ?? $before[$key])[0];
            $from = $before[$key][1] ?? null;
            $to = $after[$key][1] ?? null;

            // The form fills footage mode with a default, so only a switch between two modes is an edit.
            if (($from === null || $to === null) && str_ends_with($field, '|footage_mode')) {
                continue;
            }

            // Order rows compare only the items present on both sides; adding, removing, or renaming is not a reorder.
            if (str_ends_with($field, '||order')) {
                $old = json_decode($from ?? '[]', true);
                $new = json_decode($to ?? '[]', true);

                if (array_keys(array_intersect_key($old, $new)) === array_keys(array_intersect_key($new, $old))) {
                    continue;
                }

                [$from, $to] = [implode(', ', $old), implode(', ', $new)];
            }

            $this->workflowService->recordChange($content, $field, $from, $to, $actor);
        }
    }

    /**
     * Editable values keyed by a stable identity, each with its History field and value. Sheet entries are named
     * "sheet|key" or "sheet|list|item|prop"; list items are matched by their id, so a rename stays one change.
     *
     * @return array<string, array{0: string, 1: ?string}>
     */
    private function historyValues(Content $content): array
    {
        $values = [];
        $columns = [
            'title' => $content->title,
            'platform_id' => $content->platform_id === null ? null : (string) $content->platform_id,
            'priority' => $content->priority,
            'notes' => $content->notes,
            'type_no' => (string) $content->type_no,
            'created_date' => $content->created_date?->toDateString(),
            'production_start_date' => $content->production_start_date?->toDateString(),
        ];

        foreach ($columns as $field => $value) {
            $values[$field] = [$field, $value];
        }

        foreach ((array) $content->sheet as $key => $value) {
            if (! is_array($value)) {
                $values["sheet|{$key}"] = ["sheet|{$key}", $value === null ? null : (string) $value];

                continue;
            }

            $names = [];

            foreach (array_values($value) as $index => $item) {
                if (! is_array($item)) {
                    continue;
                }

                $label = trim((string) ($item['label'] ?? '')) ?: 'Bagian '.($index + 1);
                $name = mb_substr(str_replace('|', '/', $label), 0, 100);
                $id = 'item:'.($item['id'] ?? $index);
                $names[$id] = $name;

                // Upload progress and status are transfer state, not content.
                foreach (array_diff_key($item, array_flip(['id', 'upload_progress', 'footage_status'])) as $prop => $entry) {
                    $values["sheet|{$key}|{$id}|{$prop}"] = [
                        "sheet|{$key}|{$name}|{$prop}",
                        is_scalar($entry) ? (string) $entry : null,
                    ];
                }
            }

            $values["sheet|{$key}||order"] = ["sheet|{$key}||order", json_encode($names)];
        }

        return $values;
    }

    /**
     * A new content must start at Status Produksi semantic Script.
     */
    private function assertInitialProductionStatusAllowed(string $productionStatus): string
    {
        $semantic = Option::query()
            ->where('key', 'creative')
            ->where('id', $productionStatus)
            ->value('semantic');

        if ((string) $semantic !== self::INITIAL_PRODUCTION_STATUS_SEMANTIC) {
            throw ValidationException::withMessages([
                'production_status' => ['Status Produksi awal konten baru harus Script.'],
            ]);
        }

        return (string) $semantic;
    }
}
