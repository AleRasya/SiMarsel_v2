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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WorksheetContentController extends Controller
{
    public function __construct(private WorksheetContentService $worksheetService) {}

    public function index(WorksheetContentIndexRequest $request): AnonymousResourceCollection
    {
        $filter = $request->filter();
        $paginator = $this->worksheetService->list($filter, $request->perPage());

        return WorksheetContentResource::collection($paginator)->additional([
            'meta' => [
                'filter' => $filter->toArray(),
                'date_basis' => 'created_date',
            ],
        ]);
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
        $updated = $this->worksheetService->update($content, $request->validated());

        return WorksheetContentDetailResource::make($updated);
    }
}
