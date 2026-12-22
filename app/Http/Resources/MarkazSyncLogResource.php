<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MarkazSyncLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $error = null;
        if ($this->error_message !== null) {
            preg_match('/reason=([a-z_]+)/', $this->error_message, $match);
            $error = match ($match[1] ?? '') {
                'http_error', 'connection_failed' => 'Markaz tidak dapat dihubungi atau menolak request. Coba tarik ulang setelah koneksi pulih.',
                'token_missing_or_expired', 'invalid_token', 'token_rejected' => 'Token Markaz kedaluwarsa. Perbarui token sebelum menarik ulang data.',
                'local_rate_limit', 'request_busy', 'unit_busy' => 'Proses menunggu batas request atau pekerjaan lain. Periksa antrean.',
                'job_terminated' => 'Proses terhenti sebelum selesai. Periksa worker lalu tarik ulang.',
                default => 'Data belum dapat diproses lengkap. Periksa konfigurasi atau coba tarik ulang.',
            };
        }

        return [
            'id' => $this->id, 'platform' => $this->platform?->name ?? 'Platform tidak tersedia',
            'dataset' => $this->sync_type, 'trigger' => $this->trigger_type, 'status' => $this->status,
            'date_from' => $this->date_from?->toDateString(), 'date_to' => $this->date_to?->toDateString(),
            'started_at' => $this->started_at?->toIso8601String(), 'finished_at' => $this->finished_at?->toIso8601String(),
            'records_fetched' => $this->records_fetched ?? 0, 'records_created' => $this->records_created ?? 0,
            'records_updated' => $this->records_updated ?? 0, 'error' => $error,
        ];
    }
}
