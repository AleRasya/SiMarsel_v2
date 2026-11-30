<?php

namespace App\Services\Markaz;

use App\Exceptions\MarkazApiException;
use Closure;
use Illuminate\Cache\Repository;
use Illuminate\Support\Facades\Cache;

class MarkazExecutionGuard
{
    public function assertSharedConfiguration(bool $requireWorker = true): void
    {
        $store = config('markaz.cache_store') ?: config('cache.default');
        if (($requireWorker && ! extension_loaded('pcntl'))
            || ! in_array(config("cache.stores.{$store}.driver"), ['database', 'redis'], true)
            || config('queue.connections.markaz.driver') !== 'database'
            || (int) config('queue.connections.markaz.retry_after') <= 930) {
            throw new MarkazApiException('invalid_execution_configuration');
        }
    }

    public function cache(): Repository
    {
        return Cache::store(config('markaz.cache_store'));
    }

    /** Coarser than a date-range lock: all ranges and triggers share the same platform/dataset lock. */
    public function unit(int $platformId, string $dataset, Closure $callback): mixed
    {
        $lock = $this->cache()->lock("markaz:unit:{$platformId}:{$dataset}", 930);
        if (! $lock->get()) {
            throw new MarkazApiException('unit_busy', retryAfterSeconds: 30);
        }
        try {
            return $callback();
        } finally {
            $lock->release();
        }
    }

    /** Reserve attempts under the same lock that serializes HTTP, including calls outside queue jobs. */
    public function request(#[\SensitiveParameter] string $token, Closure $callback): mixed
    {
        $cache = $this->cache();
        $lock = $cache->lock('markaz:http', (int) config('markaz.timeout') + 10);
        if (! $lock->get()) {
            throw new MarkazApiException('request_busy', retryAfterSeconds: 1);
        }
        $key = 'markaz:rate:'.hash('sha256', $token);
        try {
            $now = now()->timestamp;
            $cooldown = (int) $cache->get($key.':cooldown', 0);
            if ($cooldown > $now) {
                throw new MarkazApiException('local_rate_limit', retryAfterSeconds: $cooldown - $now);
            }
            $attempts = array_values(array_filter($cache->get($key, []), fn (int $at) => $at > $now - 60));
            if (count($attempts) >= 60) {
                throw new MarkazApiException('local_rate_limit', retryAfterSeconds: max(1, $attempts[0] + 60 - $now));
            }
            $attempts[] = $now;
            $cache->put($key, $attempts, 120);
            try {
                return $callback();
            } catch (MarkazApiException $exception) {
                if ($exception->httpStatus === 429) {
                    $delay = max(1, $exception->retryAfterSeconds ?? 60);
                    $cache->put($key.':cooldown', now()->timestamp + $delay, $delay + 60);
                }
                throw $exception;
            }
        } finally {
            $lock->release();
        }
    }
}
