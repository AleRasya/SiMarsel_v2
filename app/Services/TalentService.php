<?php

namespace App\Services;

use App\Models\Option;
use App\Support\CreativeDeskDashboardFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Data Talent: the names offered as Nama Talent in Create Konten, stored as options(key = talentName). Every query is
 * scoped to that key, so other option lists are never read or changed here. Hapus archives a talent: it leaves the
 * list and the dropdown, while contents that use it keep its id and label.
 */
class TalentService
{
    private const KEY = CreativeDeskDashboardFilter::OPTION_KEY_TALENT;

    /**
     * @return Collection<int, Option>
     */
    public function list(): Collection
    {
        return $this->activeTalents()->get();
    }

    public function create(string $label): Option
    {
        return DB::transaction(function () use ($label): Option {
            // Locks every Talent row, archived ones included, so two requests cannot take the same next id.
            $talents = Option::query()->where('key', self::KEY)->lockForUpdate()->get(['id', 'sort']);

            return Option::create([
                'id' => self::KEY.':'.($talents->max(fn (Option $talent): int => (int) Str::after($talent->id, ':')) + 1),
                'key' => self::KEY,
                'label' => $label,
                'sort' => $talents->max('sort') + 1,
            ]);
        });
    }

    public function rename(string $id, string $label): Option
    {
        $talent = $this->activeTalents()->findOrFail($id);
        $talent->update(['label' => $label]);

        return $talent;
    }

    public function archive(string $id): void
    {
        $this->activeTalents()->findOrFail($id)->update(['archived' => true]);
    }

    /**
     * @return Builder<Option>
     */
    private function activeTalents(): Builder
    {
        return Option::query()->forKey(self::KEY)->active();
    }
}
