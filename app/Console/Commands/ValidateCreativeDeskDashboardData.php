<?php

namespace App\Console\Commands;

use App\Services\CreativeDeskDashboardDataValidator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('creative-desk:validate-dashboard-data {--connection= : Nama koneksi database yang akan divalidasi} {--json : Cetak hasil validasi dalam format JSON}')]
#[Description('Validasi read-only sumber data, schema, relasi, dan integritas data Dashboard CreativeDesk terhadap ERD To-Be (SAV-15)')]
class ValidateCreativeDeskDashboardData extends Command
{
    public function handle(CreativeDeskDashboardDataValidator $validator): int
    {
        $connection = $this->option('connection');
        $connectionName = is_string($connection) && $connection !== '' ? $connection : null;

        if ($connectionName !== null && ! array_key_exists($connectionName, config('database.connections', []))) {
            $this->error("Koneksi database '{$connectionName}' tidak terdaftar pada config/database.php.");

            return self::FAILURE;
        }

        $db = DB::connection($connectionName);
        $results = $validator->validate($connectionName);
        $passed = $validator->passed($results);
        $summary = $validator->summary($results);

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'connection' => $db->getName(),
                'driver' => $db->getDriverName(),
                'passed' => $passed,
                'summary' => $summary,
                'results' => $results,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return $passed ? self::SUCCESS : self::FAILURE;
        }

        $this->table(
            ['Pemeriksaan', 'Hasil', 'Detail'],
            array_map(fn (array $row) => [$row['check'], $row['status'], $row['detail']], $results),
        );

        $this->line(sprintf(
            'Koneksi: %s (%s) | Ringkasan: %d PASS, %d WARN, %d FAIL, %d SKIP',
            $db->getName(),
            $db->getDriverName(),
            $summary['pass'],
            $summary['warn'],
            $summary['fail'],
            $summary['skip'],
        ));

        if (! $passed) {
            $this->error('Validasi gagal. Periksa baris FAIL sebelum melanjutkan implementasi Dashboard.');

            return self::FAILURE;
        }

        $this->info('Validasi lulus.');

        return self::SUCCESS;
    }
}
