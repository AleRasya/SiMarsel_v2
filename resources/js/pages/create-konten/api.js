import { errorMessage, http, validationErrors } from '../../http.js';
import { computeDeadlineMeta, getTodayWibDate, isContentPosted } from './state.js';

const BASE = '/api/creative-desk/contents';

export function formatWibTimestamp(isoString) {
    if (!isoString) {
        return '-';
    }
    const raw = String(isoString).trim();
    const parsed = new Date(raw);
    if (Number.isNaN(parsed.getTime())) {
        return raw;
    }

    const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: 'Asia/Jakarta',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    }).formatToParts(parsed);

    const byType = Object.fromEntries(parts.map((part) => [part.type, part.value]));
    return `${byType.year}-${byType.month}-${byType.day} ${byType.hour}:${byType.minute} WIB`;
}

export function mapDeadlineHistoryItem(event) {
    return {
        id: event.id,
        field: event.field ?? 'upload_date',
        from_value: event.from_value ?? null,
        to_value: event.to_value ?? null,
        reason: event.reason ?? null,
        is_initial: typeof event.is_initial === 'boolean' ? event.is_initial : !event.from_value,
        user_id: event.user_id ?? null,
        actor_name: event.actor_fullname || 'Pengguna tidak diketahui',
        actor_active: typeof event.actor_is_active === 'boolean' ? event.actor_is_active : true,
        at: formatWibTimestamp(event.at),
    };
}

export function mergeWorkflowDeadlineState(existingContent, workflowData, referenceDate = getTodayWibDate()) {
    if (!existingContent || !workflowData) {
        return existingContent;
    }

    const mappedDeadlineEvents = Array.isArray(workflowData.deadline_history)
        ? workflowData.deadline_history.map(mapDeadlineHistoryItem)
        : [];
    const nonDeadlineEvents = Array.isArray(existingContent.events)
        ? existingContent.events.filter((ev) => ev.field !== 'upload_date')
        : [];

    const nextUploadDate = workflowData.upload_date ?? null;
    const nextCreativeStatus = workflowData.creative_status ?? existingContent.creative_status;
    const isPosted = isContentPosted({
        ...existingContent,
        creative_status: nextCreativeStatus,
    });
    const deadlineMeta = computeDeadlineMeta(nextUploadDate, referenceDate, { isPosted });

    return {
        ...existingContent,
        archived: typeof workflowData.archived === 'boolean' ? workflowData.archived : existingContent.archived,
        creative_status: nextCreativeStatus,
        upload_date: nextUploadDate,
        deadline_state: deadlineMeta.deadline_state,
        deadline_note: deadlineMeta.deadline_note,
        events: [...mappedDeadlineEvents, ...nonDeadlineEvents],
    };
}

export async function fetchContentWorkflow(contentId) {
    const response = await http(`${BASE}/${encodeURIComponent(contentId)}/workflow`);
    return response?.data ?? null;
}

export async function updateContentDeadline(contentId, { currentUploadDate = null, uploadDate, reason = '' }) {
    const trimmedDate = String(uploadDate ?? '').trim();
    const normalizedCurrent = currentUploadDate ? String(currentUploadDate).trim() : null;

    if (normalizedCurrent && trimmedDate === normalizedCurrent) {
        return { skipped: true, data: null };
    }

    const body = normalizedCurrent
        ? { upload_date: trimmedDate, reason: String(reason ?? '').trim() }
        : { upload_date: trimmedDate };

    const response = await http(`${BASE}/${encodeURIComponent(contentId)}/deadline`, {
        method: 'PATCH',
        body,
    });

    return { skipped: false, data: response?.data ?? null };
}

export function describeCreateKontenError(error, fallback = 'Terjadi kesalahan saat memproses permintaan.') {
    if (!('status' in Object(error))) {
        return {
            kind: 'network',
            message: 'Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.',
            fields: {},
        };
    }

    if (error.status === 422) {
        const rawFields = validationErrors(error);
        const fields = {};
        if (rawFields.upload_date) {
            fields.upload_date = rawFields.upload_date;
        }
        if (rawFields.reason) {
            fields.reason = rawFields.reason;
            fields.deadline_reason = rawFields.reason;
        }
        if (rawFields.content) {
            fields.content = rawFields.content;
        }
        const message = rawFields.content || errorMessage(error, 'Data yang dikirim tidak valid.');
        return { kind: 'validation', message, fields };
    }

    if (error.status === 404) {
        return { kind: 'not-found', message: 'Data konten tidak ditemukan di server.', fields: {} };
    }

    if (error.status === 401 || error.status === 419) {
        return {
            kind: 'session',
            message: error.status === 401 ? 'Sesi berakhir. Silakan login kembali.' : errorMessage(error),
            fields: {},
        };
    }

    return { kind: 'server', message: errorMessage(error, fallback), fields: {} };
}
