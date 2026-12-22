<?php

namespace App\Http\Controllers\CreativeDesk;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreativeDesk\TalentRequest;
use App\Http\Resources\TalentResource;
use App\Models\Content;
use App\Services\TalentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class TalentController extends Controller
{
    public function __construct(private TalentService $talentService) {}

    public function index(): AnonymousResourceCollection
    {
        return TalentResource::collection($this->talentService->list())->additional([
            // Tambah, Edit, and Hapus; the write routes check the same rule.
            'meta' => ['can_manage' => Gate::allows('manage', Content::class)],
        ]);
    }

    public function store(TalentRequest $request): JsonResponse
    {
        return TalentResource::make($this->talentService->create($request->validated('label')))
            ->response()
            ->setStatusCode(201);
    }

    public function update(TalentRequest $request, string $talent): TalentResource
    {
        return TalentResource::make($this->talentService->rename($talent, $request->validated('label')));
    }

    public function destroy(string $talent): JsonResponse
    {
        $this->talentService->archive($talent);

        return response()->json(['message' => 'Data Talent berhasil dihapus.']);
    }
}
