<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Content;
use App\Models\Option;
use App\Policies\ContentPolicy;
use App\Support\CreativeDeskDashboardFilter;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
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
        'production_start_date',
        'script_status',
        'qc_status',
        'priority',
        'notes',
        'sheet',
    ];

    /**
     * Status Produksi semantics owned by PATCH /creative-status because they set production_done_at, published_date, and KPI credit.
     *
     * @var list<string>
     */
    private const STATUS_ENDPOINT_ONLY_SEMANTICS = ['Ready', 'Posted'];

    public function __construct(
        private ContentWorkflowService $workflowService,
        private ContentPolicy $contentPolicy,
    ) {}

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
            ->with(['pic.division', 'picDivision']);

        $query->where('contents.created_date', '>=', $filter->dateFrom());

        $nextDay = $filter->nextDayDateString();
        if ($nextDay !== null) {
            $query->where('contents.created_date', '<', $nextDay);
        }

        $query
            ->when($filter->apps !== [], fn (Builder $q) => $q->whereIn('contents.app', $filter->apps))
            ->when($filter->types !== [], fn (Builder $q) => $q->whereIn('contents.type', $filter->types))
            ->when($filter->statuses !== [], fn (Builder $q) => $q->whereIn('contents.creative_status', $filter->statuses))
            ->when($filter->picIds !== [], fn (Builder $q) => $q->whereIn('contents.pic_account_id', $filter->picIds))
            ->when($filter->divisionIds !== [], fn (Builder $q) => $q->whereIn('contents.pic_division_id', $filter->divisionIds));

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
            'pic.division',
            'picDivision',
            'publisher',
        ]);

        return $this->workflowService->show($content);
    }

    /**
     * Create a new Worksheet content using only validated payload fields without hardcoded status IDs.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, Account $actor): Content
    {
        $this->assertInitialCreativeStatusAllowed((string) $data['creative_status'], $actor);

        return DB::transaction(function () use ($data): Content {
            $type = (string) $data['type'];

            $attributes = [
                'title' => trim((string) $data['title']),
                'app' => (string) $data['app'],
                'type' => $type,
                'type_no' => $data['type_no'] ?? null,
                'created_date' => $data['created_date']
                    ?? CarbonImmutable::now(CreativeDeskDashboardFilter::TIMEZONE)->toDateString(),
                'production_start_date' => $data['production_start_date'] ?? null,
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

            $content = new Content($attributes);
            $this->workflowService->syncScriptReadyAt($content, $attributes['script_status']);
            $content->save();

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

            if (array_key_exists('script_status', $updates) && $updates['script_status'] !== $locked->script_status) {
                $this->workflowService->syncScriptReadyAt($locked, (string) $updates['script_status']);
            }

            if ($updates !== []) {
                $locked->forceFill($updates)->save();
            }

            return $this->show($locked->fresh());
        });
    }

    /**
     * A new content may start at any Status Produksi the actor is allowed to assign, except Ready/Posted.
     */
    private function assertInitialCreativeStatusAllowed(string $creativeStatus, Account $actor): void
    {
        $semantic = Option::query()
            ->where('key', 'creative')
            ->where('id', $creativeStatus)
            ->value('semantic');

        if (in_array((string) $semantic, self::STATUS_ENDPOINT_ONLY_SEMANTICS, true)) {
            throw ValidationException::withMessages([
                'creative_status' => ['Konten baru tidak dapat langsung berstatus Ready atau Posted; ubah lewat PATCH /api/creative-desk/contents/{content}/creative-status.'],
            ]);
        }

        $authorization = $this->contentPolicy->changeCreativeStatus($actor, null, $semantic !== null ? (string) $semantic : null);

        if ($authorization->denied()) {
            throw new AuthorizationException($authorization->message());
        }
    }
}
