import { download } from '../../export';
import { errorMessage, httpBlob, validationErrors } from '../../http';

export const FORMATS = Object.freeze([
    { value: 'xlsx', label: 'Excel' },
    { value: 'csv', label: 'CSV' },
]);

export const LIST_EXPORT_STATUS = Object.freeze({
    loading: 'Menyiapkan file Daftar Transaksi…',
    done: 'Daftar Transaksi berhasil diunduh.',
    failed: 'Gagal mengekspor Daftar Transaksi. Coba lagi.',
});

const downloadTransactions = (query) => httpBlob(`/api/performance/transactions/export?${query}`);

/**
 * Ekspor Daftar Transaksi (FIX-14): every row of the list filter shown (`exportQuery` of the enclosing
 * performanceTransactions, which has no page), as Excel or CSV.
 */
export default function transactionExport({ fetchFile = downloadTransactions, save = download } = {}) {
    return {
        formats: FORMATS,
        format: FORMATS[0].value,
        exporting: false,
        exportMessage: '',
        exportFailed: false,

        clearExportStatus() {
            if (!this.exporting) this.exportMessage = '';
        },

        async exportList() {
            if (this.exporting || this.mainQuery === null) return;

            const params = new URLSearchParams(this.exportQuery);
            params.set('format', this.format);

            this.exporting = true;
            this.exportFailed = false;
            this.exportMessage = LIST_EXPORT_STATUS.loading;

            try {
                const { blob, fileName } = await fetchFile(params.toString());
                save(blob, fileName ?? `daftar_transaksi.${params.get('format')}`);
                this.exportMessage = LIST_EXPORT_STATUS.done;
            } catch (error) {
                this.exportFailed = true;
                this.exportMessage = (error?.status === 422 && Object.values(validationErrors(error))[0])
                    || errorMessage(error, LIST_EXPORT_STATUS.failed);
            } finally {
                this.exporting = false;
            }
        },
    };
}
