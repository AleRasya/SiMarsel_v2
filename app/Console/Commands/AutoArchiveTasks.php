<?php

namespace App\Console\Commands;

use App\Services\TaskService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('tasks:auto-archive {--days= : Archive Done tasks finished more than this many days ago (default: tasklist.auto_archive_days)}')]
#[Description('Archive the Done tasks that finished more than the configured number of days ago')]
class AutoArchiveTasks extends Command
{
    public function handle(TaskService $tasks): int
    {
        $days = $this->option('days') ?? config('tasklist.auto_archive_days');

        if (! is_numeric($days) || (int) $days < 1) {
            $this->info('Arsip otomatis nonaktif: TASKLIST_AUTO_ARCHIVE_DAYS belum diisi dengan angka 1 atau lebih.');

            return self::SUCCESS;
        }

        $archived = $tasks->autoArchive((int) $days);

        $this->info("{$archived} tugas Done yang selesai lebih dari {$days} hari lalu diarsipkan.");

        return self::SUCCESS;
    }
}
