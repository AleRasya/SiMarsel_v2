<?php

namespace App\Services\Markaz;

use App\Jobs\Markaz\SyncMarkazUnit;
use App\Models\Platform;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use LogicException;

class MarkazSyncDispatcher
{
    public function hourly(): void
    {
        $this->dispatch(false);
    }

    public function finalize(): void
    {
        $this->dispatch(true);
    }

    private function dispatch(bool $finalize): void
    {
        if (! config('markaz.enabled')) {
            return;
        }
        app(MarkazExecutionGuard::class)->assertSharedConfiguration();
        $platforms = $this->platforms();
        $cycle = CarbonImmutable::now('Asia/Jakarta')->startOfHour();
        $from = $cycle->subDays($finalize ? 2 : 1)->toDateString();
        $to = $cycle->subDays($finalize ? 1 : 0)->toDateString();
        foreach ($platforms as $platform) {
            SyncMarkazUnit::dispatch($platform->id, 'transaction', $from, $to, $cycle->toIso8601String(), publishSnapshots: true);
            SyncMarkazUnit::dispatch($platform->id, 'downloader', $finalize ? $from : $to, $to, $cycle->toIso8601String(), publishSnapshots: true);
        }
    }

    /** @return Collection<int, Platform> */
    public function platforms(): Collection
    {
        $slugs = config('markaz.platforms', []);
        if ($slugs === []) {
            throw new LogicException('Configure Markaz rollout platforms before enabling sync.');
        }
        $platforms = Platform::query()->when($slugs !== ['*'], fn ($query) => $query->whereIn('slug', $slugs))->orderBy('id')->get();
        if ($platforms->isEmpty() || ($slugs !== ['*'] && count(array_unique($slugs)) !== $platforms->count())) {
            throw new LogicException('Markaz rollout contains an unknown platform.');
        }

        return $platforms;
    }
}
