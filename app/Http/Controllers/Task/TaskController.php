<?php

namespace App\Http\Controllers\Task;

use App\Enums\TaskReviewDecision;
use App\Http\Controllers\Controller;
use App\Http\Requests\Task\ArchiveTaskRequest;
use App\Http\Requests\Task\AssignTaskRequest;
use App\Http\Requests\Task\BulkArchiveTasksRequest;
use App\Http\Requests\Task\ChangeTaskStatusRequest;
use App\Http\Requests\Task\DecideTaskDivisionRequest;
use App\Http\Requests\Task\DeleteTaskRequest;
use App\Http\Requests\Task\ReopenTaskRequest;
use App\Http\Requests\Task\ReviewTaskRequest;
use App\Http\Requests\Task\StoreTaskCommentRequest;
use App\Http\Requests\Task\StoreTaskDivisionRequest;
use App\Http\Requests\Task\StoreTaskEvidenceRequest;
use App\Http\Requests\Task\StoreTaskRequest;
use App\Http\Requests\Task\TaskCalendarRequest;
use App\Http\Requests\Task\TaskListRequest;
use App\Http\Requests\Task\TaskScheduleRequest;
use App\Http\Requests\Task\UpdateTaskRequest;
use App\Http\Resources\CalendarDeadlineResource;
use App\Http\Resources\CalendarEventResource;
use App\Http\Resources\ScheduleItemResource;
use App\Http\Resources\TaskActivityResource;
use App\Http\Resources\TaskCommentResource;
use App\Http\Resources\TaskDetailResource;
use App\Http\Resources\TaskEvidenceResource;
use App\Http\Resources\TaskPreviewResource;
use App\Http\Resources\TaskResource;
use App\Http\Resources\TaskReviewResource;
use App\Models\Task;
use App\Models\TaskEvidence;
use App\Models\TaskRequest;
use App\Services\TaskActivityService;
use App\Services\TaskCalendarService;
use App\Services\TaskCommentService;
use App\Services\TaskEvidenceService;
use App\Services\TaskRequestService;
use App\Services\TaskReviewService;
use App\Services\TaskScheduleService;
use App\Services\TaskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TaskController extends Controller
{
    public function __construct(private TaskService $taskService) {}

    public function meta(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->taskService->meta($request->user())]);
    }

    public function index(TaskListRequest $request): AnonymousResourceCollection
    {
        $result = $this->taskService->list(
            $request->user(),
            $request->filters(),
            $request->sort(),
            $request->direction(),
            $request->perPage(),
        );

        return TaskResource::collection($result['tasks'])->additional([
            'meta' => ['status_counts' => $result['status_counts']],
        ]);
    }

    public function schedule(TaskScheduleRequest $request, TaskScheduleService $service): AnonymousResourceCollection
    {
        return ScheduleItemResource::collection(
            $service->schedule($request->user(), $request->from(), $request->to(), $request->division()),
        );
    }

    public function calendar(TaskCalendarRequest $request, TaskCalendarService $service): JsonResponse
    {
        $calendar = $service->calendar($request->user(), $request->month(), $request->division());

        return response()->json(['data' => [
            'events' => CalendarEventResource::collection($calendar['events'])->resolve($request),
            'deadlines' => CalendarDeadlineResource::collection($calendar['deadlines'])->resolve($request),
        ]]);
    }

    public function createOptions(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->taskService->createOptions($request->user())]);
    }

    public function store(StoreTaskRequest $request): JsonResponse
    {
        $task = $this->taskService->create($request->user(), $request->validated());

        return TaskDetailResource::make($task)
            ->additional(['message' => 'Tugas berhasil dibuat.'])
            ->response()
            ->setStatusCode(201);
    }

    public function show(Task $task): TaskDetailResource
    {
        return TaskDetailResource::make($this->taskService->detail($task));
    }

    /**
     * Summary of one task for the Calendar pop-up, read fresh from the database.
     */
    public function preview(Task $task): TaskPreviewResource
    {
        return TaskPreviewResource::make($this->taskService->preview($task));
    }

    public function destroy(DeleteTaskRequest $request, Task $task): JsonResponse
    {
        $this->taskService->delete($request->user(), $task, $request->validated());

        return response()->json(['message' => 'Tugas berhasil dihapus.']);
    }

    public function reopen(ReopenTaskRequest $request, Task $task): TaskDetailResource
    {
        $task = $this->taskService->reopen($request->user(), $task, $request->validated());

        return TaskDetailResource::make($task)->additional(['message' => 'Tugas berhasil dibuka kembali.']);
    }

    public function archive(ArchiveTaskRequest $request, Task $task): TaskDetailResource
    {
        $task = $this->taskService->archive($request->user(), $task, $request->validated());

        return TaskDetailResource::make($task)->additional(['message' => 'Tugas berhasil diarsipkan.']);
    }

    public function unarchive(ArchiveTaskRequest $request, Task $task): TaskDetailResource
    {
        $task = $this->taskService->unarchive($request->user(), $task, $request->validated());

        return TaskDetailResource::make($task)->additional(['message' => 'Tugas berhasil dikeluarkan dari arsip.']);
    }

    public function bulkArchive(BulkArchiveTasksRequest $request): JsonResponse
    {
        $count = $this->taskService->bulkArchive($request->user(), $request->validated());

        return response()->json(['message' => "{$count} tugas berhasil diarsipkan.", 'archived' => $count]);
    }

    public function destroyEvidence(Request $request, Task $task, TaskEvidence $evidence, TaskEvidenceService $service): JsonResponse
    {
        $data = $request->validate(
            ['reason' => ['nullable', 'string', 'max:1000']],
            ['reason.*' => 'Alasan maksimal 1000 karakter.'],
        );

        $service->delete($task, $evidence, $request->user(), $data['reason'] ?? null);

        return response()->json(['message' => 'Evidence berhasil dihapus.']);
    }

    public function activities(Task $task, TaskActivityService $service): AnonymousResourceCollection
    {
        return TaskActivityResource::collection($service->list($task));
    }

    public function evidences(Task $task, TaskEvidenceService $service): AnonymousResourceCollection
    {
        return TaskEvidenceResource::collection($service->list($task));
    }

    public function storeEvidence(StoreTaskEvidenceRequest $request, Task $task, TaskEvidenceService $service): JsonResponse
    {
        $evidence = $service->store($task, $request->user(), $request->validated());

        return TaskEvidenceResource::make($evidence)
            ->additional(['message' => 'Bukti tugas berhasil dikirim.'])
            ->response()
            ->setStatusCode(201);
    }

    public function downloadEvidence(Task $task, TaskEvidence $evidence, TaskEvidenceService $service): StreamedResponse
    {
        return $service->download($task, $evidence);
    }

    public function previewEvidence(Task $task, TaskEvidence $evidence, TaskEvidenceService $service): StreamedResponse
    {
        return $service->preview($task, $evidence);
    }

    public function update(UpdateTaskRequest $request, Task $task): TaskDetailResource
    {
        $task = $this->taskService->update($request->user(), $task, $request->validated());

        return TaskDetailResource::make($task)->additional(['message' => 'Tugas berhasil diperbarui.']);
    }

    public function changeStatus(ChangeTaskStatusRequest $request, Task $task): TaskDetailResource
    {
        $task = $this->taskService->changeStatus($request->user(), $task, $request->validated());

        return TaskDetailResource::make($task)->additional(['message' => 'Status tugas berhasil diperbarui.']);
    }

    public function comments(Task $task, TaskCommentService $service): AnonymousResourceCollection
    {
        return TaskCommentResource::collection($service->list($task));
    }

    /**
     * 201 for a new comment; 200 with the stored comment when the same comment was just sent again.
     */
    public function storeComment(StoreTaskCommentRequest $request, Task $task, TaskCommentService $service): JsonResponse
    {
        $comment = $service->store($task, $request->user(), $request->validated());

        return TaskCommentResource::make($comment)
            ->additional(['message' => 'Komentar berhasil dikirim.'])
            ->response()
            ->setStatusCode($comment->wasRecentlyCreated ? 201 : 200);
    }

    public function reviews(Task $task, TaskReviewService $service): AnonymousResourceCollection
    {
        return TaskReviewResource::collection($service->list($task));
    }

    public function review(ReviewTaskRequest $request, Task $task, TaskReviewService $service): TaskDetailResource
    {
        $data = $request->validated();
        $task = $service->decide($request->user(), $task, $data);

        $message = $data['decision'] === TaskReviewDecision::Approve->value
            ? 'Tugas berhasil disetujui.'
            : 'Permintaan revisi berhasil dikirim.';

        return TaskDetailResource::make($task)->additional(['message' => $message]);
    }

    public function storeRequest(StoreTaskDivisionRequest $request, Task $task, TaskRequestService $requests): JsonResponse
    {
        $requests->submit($request->user(), $task, $request->validated());

        return TaskDetailResource::make($this->taskService->detail($task->refresh()))
            ->additional(['message' => 'Pengajuan dikirim.'])
            ->response()
            ->setStatusCode(201);
    }

    public function decideRequest(DecideTaskDivisionRequest $request, Task $task, TaskRequest $taskRequest, TaskRequestService $requests): TaskDetailResource
    {
        abort_unless($taskRequest->decidableBy($request->user()), 403);

        $approve = $request->validated('decision') === 'approve';
        $requests->decide($request->user(), $taskRequest, $approve, $request->validated('note'));

        return TaskDetailResource::make($this->taskService->detail($task->refresh()))
            ->additional(['message' => $approve ? 'Pengajuan disetujui.' : 'Pengajuan ditolak.']);
    }

    public function assignmentOptions(Request $request, Task $task): JsonResponse
    {
        return response()->json(['data' => $this->taskService->assignmentOptions($request->user(), $task)]);
    }

    public function assign(AssignTaskRequest $request, Task $task): TaskDetailResource
    {
        $task = $this->taskService->assign($request->user(), $task, $request->validated());

        return TaskDetailResource::make($task)->additional(['message' => 'PIC berhasil diperbarui.']);
    }
}
