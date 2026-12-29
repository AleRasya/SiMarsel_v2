<?php

namespace App\Services;

use App\Enums\MarkazTransactionStatus;
use App\Models\Platform;
use App\Models\Transaction;
use App\Repositories\TransactionListRepository;
use App\Support\SpreadsheetWriter;
use App\Support\TransactionList\TransactionListFilter;
use Generator;

/**
 * Export Daftar Transaksi (FIX-14-BE-02): every row of the list filter, without pagination, in the 14 columns of the
 * ticket, as Excel. It reads the same base query as the list (TransactionListRepository::query()) and the same financial rules
 * (TransactionListService::revenueContribution()), so the file and the list pick the same rows in the same order.
 */
class TransactionListExportService
{
    /**
     * The header, in the order of the ticket.
     */
    public const HEADERS = [
        'ID Transaksi',
        'Tanggal Dibuat',
        'Tanggal Dibayar',
        'Platform',
        'Produk',
        'Customer',
        'Metode Pembayaran',
        'Harga Paket',
        'Potongan Voucher',
        'Biaya Admin',
        'Nominal Tagihan',
        'Nominal Bersih',
        'Kontribusi Omzet',
        'Status',
    ];

    public const SHEET = 'Daftar Transaksi';

    public function __construct(
        private TransactionListRepository $transactionList,
        private TransactionListService $transactionListService,
        private SpreadsheetWriter $spreadsheetWriter,
    ) {}

    /**
     * @return array{path: string, filename: string}
     */
    public function export(TransactionListFilter $filter, string $filename): array
    {
        $path = tempnam(sys_get_temp_dir(), 'transaction-list-export-');

        $this->spreadsheetWriter->table($this->rows($filter), $path, self::SHEET);

        return ['path' => $path, 'filename' => $filename];
    }

    /**
     * The header, then one row per checkout. The cursor reads the rows one by one.
     *
     * @return Generator<int, list<string|int|float|null>>
     */
    public function rows(TransactionListFilter $filter): Generator
    {
        yield self::HEADERS;

        $platforms = Platform::query()->pluck('name', 'id');

        foreach ($this->transactionList->query($filter)->cursor() as $transaction) {
            yield $this->row($transaction, $platforms->get($transaction->platform_id));
        }
    }

    /**
     * @return list<string|int|float|null>
     */
    public function row(Transaction $transaction, ?string $platformName): array
    {
        $status = $transaction->reportStatus();

        return [
            $transaction->trx_id,
            $transaction->markaz_created_at->format('Y-m-d H:i:s'),
            $this->paidAt($transaction),
            $platformName,
            $transaction->product,
            $transaction->customer_name,
            $this->blankToNull($transaction->payment_method),
            $this->money($transaction->product_price),
            $this->money($transaction->voucher_discount),
            $this->money($transaction->admin_fee),
            $this->money($transaction->nominal),
            $this->money($transaction->effectiveNetNominal()),
            // Blank cell (not 0) when the row does not count in Omzet: Pending, claims, and group members.
            $this->money($this->transactionListService->revenueContribution($transaction)),
            MarkazTransactionStatus::labelFor($status),
        ];
    }

    /**
     * The last valid Tanggal Dibayar, or Belum tersedia when no valid paid date was ever stored.
     */
    private function paidAt(Transaction $transaction): string
    {
        if ($transaction->paid_date === null) {
            return 'Belum tersedia';
        }

        return trim($transaction->paid_date->toDateString().' '.($transaction->paid_time ?? ''));
    }

    private function money(mixed $value): ?float
    {
        return $value === null ? null : round((float) $value, 2);
    }

    private function blankToNull(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : $value;
    }
}
