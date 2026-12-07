<?php

namespace App\Services;

use App\Models\Content;
use App\Support\CreativeDeskDashboardFilter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorksheetContentService
{
    /**
     * @var list<string>
     */
    private const UPDATABLE_FIELDS = [
        'title',
        'app',
        'type_no',
        'created_date',
        'script_status',
        'qc_status',
        'priority',
        'notes',
        'sheet',
    ];

    public function __construct(private ContentWorkflowService $workflowService) {}

    /**
     * Paginated list of active (non-archived) Worksheet contents using the shared SAV-16 filter contract.
     * Period filtering defaults to contents.created_date with half-open [dateFrom, nextDay) bounds.
     *
     * @return LengthAwarePaginator<int, Content>
     */
    public function list(CreativeDeskDashboardFilter $filter, int $perPage): LengthAwarePaginator
    {
        $query = Content::query()
            ->forWorksheet()
            ->with('editor.division');

        $query->where('contents.created_date', '>=', $filter->dateFrom());

        $nextDay = $filter->nextDayDateString();
        if ($nextDay !== null) {
            $query->where('contents.created_date', '<', $nextDay);
        }

        $query
            ->when($filter->apps !== [], fn (Builder $q) => $q->whereIn('contents.app', $filter->apps))
            ->when($filter->types !== [], fn (Builder $q) => $q->whereIn('contents.type', $filter->types))
            ->when($filter->statuses !== [], fn (Builder $q) => $q->whereIn('contents.creative_status', $filter->statuses))
            ->when($filter->editorIds !== [], fn (Builder $q) => $q->whereIn('contents.editor_account_id', $filter->editorIds))
            ->when($filter->divisionIds !== [], function (Builder $q) use ($filter): void {
                $q->whereHas('editor', fn (Builder $editorQuery) => $editorQuery->whereIn('division_id', $filter->divisionIds));
            });

        return $query
            ->orderByDesc('contents.created_date')
            ->orderByDesc('contents.id')
            ->paginate($perPage);
    }

    /**
     * Load full Worksheet detail including active/archived status and existing workflow histories.
     */
    public function show(Content $content): Content
    {
        $content->load([
            'appOption',
            'scriptStatusOption',
            'talentStatusOption',
            'talentNameOption',
            'creativeStatusOption',
            'qcStatusOption',
            'marketingUser',
            'editor.division',
            'publisher',
        ]);

        return $this->workflowService->show($content);
    }

    /**
     * Create a new Worksheet content using only validated payload fields without hardcoded status IDs.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Content
    {
        return DB::transaction(function () use ($data): Content {
            $type = (string) $data['type'];

            $attributes = [
                'title' => trim((string) $data['title']),
                'app' => (string) $data['app'],
                'type' => $type,
                'type_no' => $data['type_no'] ?? null,
                'created_date' => $data['created_date']
                    ?? CarbonImmutable::now(CreativeDeskDashboardFilter::TIMEZONE)->toDateString(),
                'script_status' => (string) $data['script_status'],
                'creative_status' => (string) $data['creative_status'],
                'qc_status' => (string) $data['qc_status'],
                'talent_status' => $type === 'Video' ? ($data['talent_status'] ?? null) : null,
                'priority' => $data['priority'] ?? 'priority:1',
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : null,
                'sheet' => array_key_exists('sheet', $data) ? $data['sheet'] : null,
                'archived' => false,
                'revision' => 1,
            ];

            $content = Content::create($attributes);

            return $this->show($content->fresh());
        });
    }

    /**
     * Partially update only fields included in the validated payload; archived contents are read-only.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Content $content, array $data): Content
    {
        return DB::transaction(function () use ($content, $data): Content {
            $locked = Content::query()->lockForUpdate()->findOrFail($content->id);

            if ($locked->archived) {
                throw ValidationException::withMessages([
                    'content' => ['Konten sudah diarsipkan dan tidak dapat diubah.'],
                ]);
            }

            $updates = array_intersect_key($data, array_flip(self::UPDATABLE_FIELDS));

            if (array_key_exists('title', $updates)) {
                $updates['title'] = trim((string) $updates['title']);
            }

            if ($updates !== []) {
                $locked->forceFill($updates)->save();
            }

            return $this->show($locked->fresh());
        });
    }
}
