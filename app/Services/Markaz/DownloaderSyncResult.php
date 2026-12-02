<?php

namespace App\Services\Markaz;

use App\Models\SyncLog;

/** Keeps source finality available to the future snapshot publisher without adding a downloader column. */
final readonly class DownloaderSyncResult
{
    /** @param list<array{date: string, total: int, is_final: bool}> $days */
    public function __construct(public SyncLog $log, public array $days) {}
}
