import { download } from '../../export';
import { errorMessage, httpBlob, validationErrors } from '../../http';

export const LIST_EXPORT_STATUS = Object.freeze({
    loading: 'Menyiapkan file Daftar Transaksi…',
    done: 'Daftar Transaksi berhasil di-download.',
    failed: 'Daftar Transaksi gagal di-export. Coba lagi.',
});

const downloadTransactions = (query) => httpBlob(`/api/performance/transactions/export?${query}`);

/**
 * Export Daftar Transaksi (FIX-14): every row of the list filter shown (`exportQuery` of the enclosing
 * performanceTransactions, which has no page), as Excel.
 */
export default function transactionExport({ fetchFile = downloadTransactions, save = download } = {}) {
    return {
        exporting: false,
        exportMessage: '',
        exportFailed: false,

        clearExportStatus() {
            if (!this.exporting) this.exportMessage = '';
        },

        async exportList() {
            if (this.exporting || this.mainQuery === null) return;

            const query = this.exportQuery;

            this.exporting = true;
            this.exportFailed = false;
            this.exportMessage = LIST_EXPORT_STATUS.loading;

            try {
                const { blob, fileName } = await fetchFile(query);
                save(blob, fileName ?? 'daftar_transaksi.xlsx');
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
