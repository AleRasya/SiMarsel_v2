<?php

namespace App\Services;

use App\Models\Division;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class DivisionService
{
    /**
     * @return Collection<int, Division>
     */
    public function list(): Collection
    {
        return Division::withCount($this->counts())->orderBy('id')->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Division
    {
        return Division::create($data)->loadCount($this->counts());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Division $division, array $data): Division
    {
        $division->update($data);

        return $division->loadCount($this->counts());
    }

    /**
     * Counts every list row carries: accounts, and the tasks already deleted that go with the division.
     *
     * @return array<int|string, string|\Closure>
     */
    private function counts(): array
    {
        return ['accounts', 'tasks as trashed_tasks_count' => fn (Builder $query) => $query->onlyTrashed()];
    }

    /**
     * Tasks that were already deleted (soft delete) do not keep the division: they go with it, permanently.
     *
     * @throws ConflictHttpException when other data still refers to the division
     */
    public function delete(Division $division): void
    {
        $taskIds = [];

        try {
            DB::transaction(function () use ($division, &$taskIds): void {
                // Kunci barisnya: referensi baru menunggu sampai pengecekan dan penghapusan selesai.
                Division::whereKey($division->id)->lockForUpdate()->first();

                // A deleted task of another division that still lists this one as collaborator is not a reason to keep it.
                DB::table('task_divisions')->where('division_id', $division->id)
                    ->whereIn('task_id', DB::table('tasks')->whereNotNull('deleted_at')->select('id'))->delete();

                $used = array_filter($this->references($division->id));

                if ($used !== []) {
                    $list = collect($used)->map(fn (int $count, string $label): string => "{$count} {$label}")->values()->join(', ', ' dan ');

                    throw new ConflictHttpException("Divisi {$division->name} masih digunakan oleh {$list}.");
                }

                $taskIds = $this->purgeDeletedTasks($division->id);

                $division->delete();
            });
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }

            throw new ConflictHttpException("Divisi {$division->name} masih digunakan oleh data lain.", $exception);
        }

        // Files go only after the transaction committed, so a rollback never leaves rows pointing at missing files.
        foreach ($taskIds as $taskId) {
            Storage::disk('local')->deleteDirectory("task-evidences/{$taskId}");
        }
    }

    /**
     * Permanently removes the division's soft-deleted tasks with their activities, comments, reviews, evidence and
     * assignments. The history tables restrict physical deletes, so each one is emptied first.
     *
     * @return list<int> ids of the removed tasks
     */
    private function purgeDeletedTasks(int $divisionId): array
    {
        $ids = DB::table('tasks')->where('division_id', $divisionId)->whereNotNull('deleted_at')->pluck('id')->all();

        foreach (array_chunk($ids, 500) as $chunk) {
            DB::table('task_comments')->whereIn('task_id', $chunk)->update(['parent_comment_id' => null]);

            foreach (['task_comments', 'task_evidences', 'task_reviews', 'task_activities', 'task_assignments', 'task_divisions'] as $table) {
                DB::table($table)->whereIn('task_id', $chunk)->delete();
            }

            DB::table('tasks')->whereIn('id', $chunk)->delete();
        }

        return array_map('intval', $ids);
    }

    /**
     * Every column that refers to divisions.id and still matters. Soft-deleted tasks are not counted: they are removed with the division.
     *
     * @return array<string, int>
     */
    private function references(int $id): array
    {
        $count = fn (string $table, string $column = 'division_id'): int => DB::table($table)->where($column, $id)->count();

        return [
            'akun' => $count('accounts'),
            'tugas' => DB::table('tasks')->where('division_id', $id)->whereNull('deleted_at')->count(),
            'kolaborasi tugas' => $count('task_divisions'),
            'konten' => $count('contents', 'pic_division_id'),
            'rencana konten' => $count('calendar_plan_divisions'),
            'agenda kalender' => DB::table('calendar_events')
                ->whereNull('deleted_at')
                ->where(fn ($query) => $query
                    ->where('division_id', $id)
                    ->orWhereIn('id', DB::table('calendar_event_divisions')->where('division_id', $id)->select('calendar_event_id')))
                ->count(),
        ];
    }
}
