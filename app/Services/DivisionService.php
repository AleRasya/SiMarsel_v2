<?php

namespace App\Services;

use App\Models\Division;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class DivisionService
{
    /**
     * @return Collection<int, Division>
     */
    public function list(): Collection
    {
        return Division::withCount('accounts')->orderBy('id')->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Division
    {
        return Division::create($data)->loadCount('accounts');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Division $division, array $data): Division
    {
        $division->update($data);

        return $division->loadCount('accounts');
    }

    /**
     * @throws ConflictHttpException when other data still refers to the division
     */
    public function delete(Division $division): void
    {
        try {
            DB::transaction(function () use ($division): void {
                // Kunci barisnya: referensi baru menunggu sampai pengecekan dan penghapusan selesai.
                Division::whereKey($division->id)->lockForUpdate()->first();

                $used = array_filter($this->references($division->id));

                if ($used !== []) {
                    $list = collect($used)->map(fn (int $count, string $label): string => "{$count} {$label}")->values()->join(', ', ' dan ');

                    throw new ConflictHttpException("Divisi {$division->name} masih digunakan oleh {$list}.");
                }

                $division->delete();
            });
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }

            throw new ConflictHttpException("Divisi {$division->name} masih digunakan oleh data lain.", $exception);
        }
    }

    /**
     * Every column that refers to divisions.id. Soft-deleted tasks still count because their foreign key blocks the delete.
     *
     * @return array<string, int>
     */
    private function references(int $id): array
    {
        $count = fn (string $table, string $column = 'division_id'): int => DB::table($table)->where($column, $id)->count();

        return [
            'akun' => $count('accounts'),
            'tugas' => $count('tasks'),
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
