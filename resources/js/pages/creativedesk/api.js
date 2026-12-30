// CreativeDesk Dashboard API client (SAV-17). Uses the shared http() client (session auth, CSRF, JSON errors)
// and the shared filter contract, so every panel sends the same parameters.
import { errorMessage, http, loadErrorMessage, SESSION_EXPIRED, validationErrors } from '../../http';
import { INVALID_FILTER_CODE, mapFilterOptions, toQueryString } from './filter-contract';

const BASE = '/api/creative-desk/dashboard';

// GET a Dashboard endpoint with the shared filter and resolve its `data` payload.
// Feature tickets call this with their own path (deadlines: SAV-25, and so on).
export async function fetchDashboard(path, filter = {}) {
    const query = toQueryString(filter);
    const response = await http(`${BASE}/${path}${query ? `?${query}` : ''}`);

    return response?.data ?? null;
}

// Master options and default period for the global filter (SAV-16 /filters), mapped for the controls.
export async function fetchFilterOptions() {
    return mapFilterOptions(await fetchDashboard('filters'));
}

// One shape for every failure a panel can show: filter (invalid client filter), validation (422),
// session (401/419), forbidden (403), network or server.
export function describeError(error) {
    if (error?.code === INVALID_FILTER_CODE) {
        return { kind: 'filter', message: error.message || 'Filter tidak valid.', fields: {} };
    }

    if (!('status' in Object(error))) {
        return { kind: 'network', message: 'Tidak bisa terhubung ke server. Periksa koneksi lalu coba lagi.', fields: {} };
    }

    if (error.status === 422) {
        // Laravel's `message` appends "(and N more errors)" in English; show the first field message instead.
        const fields = validationErrors(error);

        return { kind: 'validation', message: Object.values(fields)[0] ?? errorMessage(error, 'Filter tidak valid.'), fields };
    }

    if (error.status === 401 || error.status === 419) {
        return { kind: 'session', message: error.status === 401 ? SESSION_EXPIRED : errorMessage(error), fields: {} };
    }

    // No access is not retryable: the panel says so without Coba Lagi.
    if (error.status === 403) {
        return { kind: 'forbidden', message: 'Anda tidak punya akses ke data ini.', fields: {} };
    }

    return { kind: 'server', message: loadErrorMessage(error), fields: {} };
}
