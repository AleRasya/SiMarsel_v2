<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\TaskRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TaskRequestService
{
    /**
     * @param  array{type: string, account_id?: int|string|null, division_id?: int|string|null, note?: ?string}  $data
     */
    public function submit(Account $actor, Task $task, array $data): void
    {
        DB::transaction(function () use ($actor, $task, $data) {
            // The task row lock serialises submissions, so one pending request per target holds.
            $locked = Task::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();
            $isPic = $data['type'] === TaskRequest::PIC;

            if ($reason = $locked->assignmentLockFor($actor)) {
                throw ValidationException::withMessages(['type' => $reason]);
            }

            if ($isPic) {
                $pic = $this->eligiblePic($locked, (int) $data['account_id']);
                $target = ['account_id' => $pic->id, 'division_id' => $pic->division_id];
                // A request for the candidate's former division can never be approved, so it must not block a new one.
                $locked->taskRequests()
                    ->where(['type' => TaskRequest::PIC, 'account_id' => $pic->id, 'status' => TaskRequest::PENDING])
                    ->where(fn ($query) => $query->whereNull('division_id')->orWhere('division_id', '!=', $pic->division_id))
                    ->update(['status' => TaskRequest::CANCELLED]);
            } else {
                if ((int) $data['division_id'] === $locked->division_id) {
                    throw ValidationException::withMessages(['division_id' => 'Tugas sudah berada di divisi tersebut.']);
                }

                $target = ['account_id' => null, 'division_id' => (int) $data['division_id']];
            }

            $pending = $locked->taskRequests()
                ->where(['type' => $data['type'], 'status' => TaskRequest::PENDING])
                ->when($isPic, fn ($query) => $query->where('account_id', $target['account_id']))
                ->exists();

            if ($pending) {
                throw ValidationException::withMessages(['type' => 'Pengajuan yang sama masih menunggu persetujuan.']);
            }

            $request = $locked->taskRequests()->create([
                'type' => $data['type'],
                ...$target,
                'from_division_id' => $locked->division_id,
                'requested_by' => $actor->id,
                'note' => $data['note'] ?? null,
                'status' => TaskRequest::PENDING,
            ]);

            $this->record($locked, $actor, TaskActivity::REQUEST_SUBMITTED, $request, $request->note);
        });
    }

    public function decide(Account $actor, TaskRequest $taskRequest, bool $approve, ?string $note): void
    {
        DB::transaction(function () use ($actor, $taskRequest, $approve, $note) {
            $task = Task::query()->whereKey($taskRequest->task_id)->lockForUpdate()->firstOrFail();
            $request = TaskRequest::query()->whereKey($taskRequest->id)->lockForUpdate()->firstOrFail();

            if ($request->status !== TaskRequest::PENDING) {
                throw ValidationException::withMessages(['decision' => 'Pengajuan ini sudah diputuskan.']);
            }

            $request->update([
                'status' => $approve ? TaskRequest::APPROVED : TaskRequest::REJECTED,
                'decided_by' => $actor->id,
                'decision_note' => $note,
                'decided_at' => now(),
            ]);

            $changes = [];

            if ($approve) {
                if ($task->division_id !== $request->from_division_id) {
                    throw ValidationException::withMessages(['decision' => 'Tugas sudah berpindah divisi. Tolak pengajuan ini.']);
                }

                if ($request->requester === null || ! $task->assignableBy($request->requester)) {
                    throw ValidationException::withMessages(['decision' => 'Pemohon sudah tidak berwenang atas tugas ini. Tolak pengajuan ini.']);
                }

                if ($task->status->value === 'done' || $task->status->inReview()) {
                    throw ValidationException::withMessages(['decision' => 'Tugas yang sedang direview atau sudah selesai tidak dapat diubah.']);
                }

                if ($request->type === TaskRequest::PIC) {
                    $pic = $this->eligiblePic($task, $request->account_id);

                    if ($pic->division_id !== $request->division_id) {
                        throw ValidationException::withMessages(['decision' => 'Calon PIC sudah pindah divisi. Ajukan ulang ke divisi yang baru.']);
                    }

                    $task->assignments()->create(['account_id' => $pic->id, 'assigned_by' => $actor->id, 'assigned_at' => now()]);
                    $changes['pics'] = ['old' => null, 'new' => [['id' => $pic->id, 'name' => $pic->fullname]]];
                } else {
                    if ($request->division_id === null) {
                        throw ValidationException::withMessages(['decision' => 'Divisi tujuan sudah tidak ada.']);
                    }

                    $changes['division'] = [
                        'old' => ['id' => $task->division_id, 'name' => $task->division->name],
                        'new' => ['id' => $request->division_id, 'name' => $request->division->name],
                    ];
                    $task->division_id = $request->division_id;
                    // The owner is never also a collaborating division.
                    $task->collaboratingDivisions()->detach($request->division_id);
                }

                $task->version++;
                $task->save();
            }

            if ($approve && $request->type === TaskRequest::PIC) {
                $notifications = app(NotificationService::class);
                $notifications->send([$request->account_id], 'task.assigned', $notifications->taskPayload($task, 'Tugas baru ditugaskan'), $actor);
            }

            $this->record($task, $actor, $approve ? TaskActivity::REQUEST_APPROVED : TaskActivity::REQUEST_REJECTED, $request, $note, $changes);
        });
    }

    private function eligiblePic(Task $task, int $accountId): Account
    {
        $pic = Account::query()->assignableAsPic()->find($accountId);

        if ($pic === null || $pic->division_id === $task->division_id || $task->assignedTo($pic)) {
            throw ValidationException::withMessages(['account_id' => 'Pilih akun aktif dari divisi lain yang belum menjadi PIC tugas ini.']);
        }

        return $pic;
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function record(Task $task, Account $actor, string $action, TaskRequest $request, ?string $note, array $changes = []): void
    {
        $changes['request'] = ['old' => null, 'new' => $request->summary()];

        if ($note !== null) {
            $changes['reason'] = ['old' => null, 'new' => $note];
        }

        $task->activities()->create(['account_id' => $actor->id, 'action' => $action, 'changes' => $changes]);
    }
}
