<?php

namespace App\Http\Controllers\CreativeDesk;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreativeDesk\UpdateContentCreativeStatusRequest;
use App\Http\Requests\CreativeDesk\UpdateContentDeadlineRequest;
use App\Http\Requests\CreativeDesk\UpdateContentEditorRequest;
use App\Http\Requests\CreativeDesk\UpdateContentResultLinkRequest;
use App\Http\Requests\CreativeDesk\UpdateContentTalentRequest;
use App\Http\Requests\CreativeDesk\UpdateContentTalentStatusRequest;
use App\Http\Resources\ContentEditorCandidateResource;
use App\Http\Resources\ContentWorkflowResource;
use App\Models\Content;
use App\Services\ContentWorkflowService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ContentWorkflowController extends Controller
{
    public function __construct(private ContentWorkflowService $workflowService) {}

    public function editorCandidates(): AnonymousResourceCollection
    {
        return ContentEditorCandidateResource::collection(
            $this->workflowService->editorCandidates(),
        );
    }

    public function show(Content $content): ContentWorkflowResource
    {
        return ContentWorkflowResource::make(
            $this->workflowService->show($content),
        );
    }

    public function updateEditor(UpdateContentEditorRequest $request, Content $content): ContentWorkflowResource
    {
        $editorAccountId = $request->validated('editor_account_id');

        $updated = $this->workflowService->assignEditor(
            $content,
            $editorAccountId === null ? null : (int) $editorAccountId,
            $request->user(),
        );

        return ContentWorkflowResource::make($updated);
    }

    public function updateTalent(UpdateContentTalentRequest $request, Content $content): ContentWorkflowResource
    {
        $updated = $this->workflowService->updateTalent(
            $content,
            $request->validated('talent_name'),
        );

        return ContentWorkflowResource::make($updated);
    }

    public function updateResultLink(UpdateContentResultLinkRequest $request, Content $content): ContentWorkflowResource
    {
        $updated = $this->workflowService->updateResultLink(
            $content,
            $request->validated('link'),
            $request->user(),
        );

        return ContentWorkflowResource::make($updated);
    }

    public function updateDeadline(UpdateContentDeadlineRequest $request, Content $content): ContentWorkflowResource
    {
        $updated = $this->workflowService->updateDeadline(
            $content,
            $request->validated('upload_date'),
            $request->validated('reason'),
            $request->user(),
        );

        return ContentWorkflowResource::make($updated);
    }

    public function updateCreativeStatus(UpdateContentCreativeStatusRequest $request, Content $content): ContentWorkflowResource
    {
        $updated = $this->workflowService->updateCreativeStatus(
            $content,
            $request->validated('creative_status'),
            $request->user(),
            $request->validated('published_date'),
        );

        return ContentWorkflowResource::make($updated);
    }

    public function updateTalentStatus(UpdateContentTalentStatusRequest $request, Content $content): ContentWorkflowResource
    {
        $updated = $this->workflowService->updateTalentStatus(
            $content,
            $request->validated('talent_status'),
        );

        return ContentWorkflowResource::make($updated);
    }
}
