<?php

namespace App\Console\Commands;

use App\Exceptions\MarkazApiException;
use App\Services\Markaz\MarkazHistoryDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use InvalidArgumentException;
use LogicException;

class BackfillMarkaz extends Command
{
    protected $signature = 'markaz:backfill
        {--platform=* : Slug platform; ulangi opsi untuk beberapa platform. Default seluruh rollout}
        {--dataset=both : transaction, downloader, atau both}
        {--from=2024-01-01 : Tanggal mulai inklusif}
        {--to= : Tanggal akhir inklusif; default kemarin WIB}
        {--dry-run : Validasi dan hitung unit tanpa memasukkan antrean}';

    protected $description = 'Daftarkan backfill Markaz pada jendela 01.00–04.00 WIB dengan prioritas terendah';

    public function handle(MarkazHistoryDispatcher $dispatcher): int
    {
        try {
            $result = $dispatcher->dispatch('backfill', (string) $this->option('from'),
                $this->option('to') ?: CarbonImmutable::now('Asia/Jakarta')->subDay()->toDateString(),
                $this->option('platform'), (string) $this->option('dataset'), (bool) $this->option('dry-run'));
        } catch (InvalidArgumentException|LogicException|MarkazApiException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->info(($this->option('dry-run') ? 'Rencana' : 'Terdaftar').': '.implode(', ', $result['platforms']).'; '.$result['from'].' sampai '.$result['to']);
        $this->line($result['queued'].' unit; '.$result['already_queued'].' unit sudah dalam antrean.');
        $this->line('Worker: markaz-sync,markaz-manual,markaz-reconcile,markaz-backfill. Histori hanya mulai 01.00–04.00 WIB; MARKAZ_SYNC_ENABLED harus aktif.');

        return self::SUCCESS;
    }
}
