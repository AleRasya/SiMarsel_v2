import { download } from '../../export';
import { errorMessage, validationErrors } from '../../http';
import { downloadDashboardReport } from './api';

const FALLBACK_FILE_NAME = 'laporan_dashboard.xlsx';

export const EXPORT_STATUS = Object.freeze({
    loading: 'Menyiapkan Laporan Dashboard…',
    done: 'Laporan Dashboard berhasil di-download.',
    failed: 'Laporan Dashboard gagal di-export. Coba lagi.',
});

/**
 * Ekspor Laporan Dashboard (FIX-14): downloads the workbook for the applied global filter (`filterQuery` and
 * `filterInvalid` of the enclosing dashboardFilter), with the trend grouping and the Jam Ramai day shown on screen,
 * which those sections report through window events.
 */
export default function dashboardReportExport({ fetchFile = downloadDashboardReport, save = download } = {}) {
    return {
        reportGranularity: null,
        reportDayOfWeek: null,
        exporting: false,
        exportMessage: '',
        exportFailed: false,

        /** A new global filter puts both sections back to their defaults. */
        resetReportChoices() {
            this.reportGranularity = null;
            this.reportDayOfWeek = null;
            if (!this.exporting) this.exportMessage = '';
        },

        rememberGranularity({ granularity = null } = {}) {
            this.reportGranularity = granularity;
        },

        rememberDay({ day_of_week: day = null } = {}) {
            this.reportDayOfWeek = day;
        },

        reportQuery() {
            const params = new URLSearchParams(this.filterQuery);
            if (this.reportGranularity) params.set('granularity', this.reportGranularity);
            if (this.reportDayOfWeek) params.set('day_of_week', this.reportDayOfWeek);

            return params.toString();
        },

        async exportReport() {
            if (this.exporting || this.filterInvalid || !this.filterQuery) return;

            this.exporting = true;
            this.exportFailed = false;
            this.exportMessage = EXPORT_STATUS.loading;

            try {
                const { blob, fileName } = await fetchFile(this.reportQuery());
                save(blob, fileName ?? FALLBACK_FILE_NAME);
                this.exportMessage = EXPORT_STATUS.done;
            } catch (error) {
                this.exportFailed = true;
                this.exportMessage = (error?.status === 422 && Object.values(validationErrors(error))[0])
                    || errorMessage(error, EXPORT_STATUS.failed);
            } finally {
                this.exporting = false;
            }
        },
    };
}
