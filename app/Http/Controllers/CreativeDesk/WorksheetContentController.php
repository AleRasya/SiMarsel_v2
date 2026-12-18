<?php

namespace App\Http\Controllers\CreativeDesk;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreativeDesk\StoreWorksheetContentRequest;
use App\Http\Requests\CreativeDesk\UpdateWorksheetContentRequest;
use App\Http\Requests\CreativeDesk\WorksheetContentIndexRequest;
use App\Http\Resources\WorksheetContentDetailResource;
use App\Http\Resources\WorksheetContentResource;
use App\Models\Content;
use App\Services\WorksheetContentService;
use App\Support\CreativeDeskDashboardFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class WorksheetContentController extends Controller
{
    public function __construct(private WorksheetContentService $worksheetService) {}

    public function index(WorksheetContentIndexRequest $request): AnonymousResourceCollection
    {
        $filter = $request->filter();
        $deadline = $request->deadline();
        $queueGroup = $request->queueGroup();
        $picMetric = $request->picMetric();
        $search = $request->search();
        $paginator = $this->worksheetService->list($filter, $request->perPage(), $deadline, $queueGroup, $request->deadlinePeriod(), $picMetric, $search, $request->assigneeId());

        return WorksheetContentResource::collection($paginator)->additional([
            'meta' => $this->worksheetMeta($filter, $deadline, $queueGroup, $picMetric, $search),
        ]);
    }

    public function summary(WorksheetContentIndexRequest $request): JsonResponse
    {
        $filter = $request->filter();
        $deadline = $request->deadline();
        $queueGroup = $request->queueGroup();
        $picMetric = $request->picMetric();
        $search = $request->search();

        return response()->json([
            'data' => $this->worksheetService->summarize($filter, $deadline, $queueGroup, $request->deadlinePeriod(), $picMetric, $search, $request->assigneeId()),
            'meta' => $this->worksheetMeta($filter, $deadline, $queueGroup, $picMetric, $search),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function worksheetMeta(
        CreativeDeskDashboardFilter $filter,
        ?string $deadline,
        ?string $queueGroup,
        ?string $picMetric,
        ?string $search,
    ): array {
        return [
            'filter' => $filter->toArray(),
            'date_basis' => $this->worksheetService->dateBasis($deadline, $queueGroup, $picMetric),
            'deadline' => $deadline,
            'queue_group' => $queueGroup,
            'pic_metric' => $picMetric,
            'search' => $search,
            // Create content and assign PICs; per-content actions come in each row's abilities.
            'can_manage' => Gate::allows('manage', Content::class),
        ];
    }

    public function show(Content $content): WorksheetContentDetailResource
    {
        return WorksheetContentDetailResource::make(
            $this->worksheetService->show($content),
        );
    }

    public function store(StoreWorksheetContentRequest $request): JsonResponse
    {
        $created = $this->worksheetService->create($request->validated(), $request->user());

        return WorksheetContentDetailResource::make($created)
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateWorksheetContentRequest $request, Content $content): WorksheetContentDetailResource
    {
        $updated = $this->worksheetService->update($content, $request->validated(), $request->user());

        return WorksheetContentDetailResource::make($updated);
    }
}
