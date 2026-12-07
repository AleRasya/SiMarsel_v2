import assert from 'node:assert/strict';
import test from 'node:test';

const calls = [];
let nextReply = async () => ({ ok: true, status: 200, json: async () => ({ data: {} }) });

globalThis.document = {
    querySelector: (selector) => (selector === 'meta[name="csrf-token"]' ? { content: 'csrf-test-token' } : null),
};
globalThis.fetch = async (url, options) => {
    calls.push({ url, options });
    return nextReply(url, options);
};

const {
    describeCreateKontenError,
    fetchContentWorkflow,
    formatWibTimestamp,
    mapDeadlineHistoryItem,
    mergeWorkflowDeadlineState,
    updateContentDeadline,
} = await import('../../resources/js/pages/create-konten/api.js');

test('fetchContentWorkflow calls GET /api/creative-desk/contents/{id}/workflow with JSON and CSRF headers', async () => {
    calls.length = 0;
    nextReply = async () => ({
        ok: true,
        status: 200,
        json: async () => ({
            data: {
                id: 1,
                upload_date: '2026-12-15',
                archived: false,
                deadline_history: [
                    {
                        id: 10,
                        field: 'upload_date',
                        from_value: null,
                        to_value: '2026-12-15',
                        reason: null,
                        is_initial: true,
                        user_id: 2,
                        actor_fullname: 'Rina Coordinator',
                        at: '2026-12-03T09:20:00+07:00',
                    },
                ],
            },
        }),
    });

    const data = await fetchContentWorkflow(1);

    assert.equal(calls.length, 1);
    assert.equal(calls[0].url, '/api/creative-desk/contents/1/workflow');
    assert.equal(calls[0].options.method, 'GET');
    assert.equal(calls[0].options.headers['X-CSRF-TOKEN'], 'csrf-test-token');
    assert.equal(calls[0].options.headers.Accept, 'application/json');
    assert.equal(data.upload_date, '2026-12-15');
    assert.equal(data.deadline_history.length, 1);
});

test('updateContentDeadline sends initial deadline without reason, changed deadline with trimmed reason, and skips unchanged date', async () => {
    calls.length = 0;
    nextReply = async () => ({
        ok: true,
        status: 200,
        json: async () => ({
            data: {
                id: 5,
                upload_date: '2026-12-10',
                deadline_history: [],
            },
        }),
    });

    // 1. Initial deadline assignment (no reason sent)
    const initialRes = await updateContentDeadline(5, {
        currentUploadDate: null,
        uploadDate: '2026-12-10',
        reason: '',
    });
    assert.equal(initialRes.skipped, false);
    assert.equal(calls.length, 1);
    assert.equal(calls[0].url, '/api/creative-desk/contents/5/deadline');
    assert.equal(calls[0].options.method, 'PATCH');
    assert.deepEqual(JSON.parse(calls[0].options.body), { upload_date: '2026-12-10' });

    // 2. Same date -> no-op, zero HTTP requests
    const unchangedRes = await updateContentDeadline(5, {
        currentUploadDate: '2026-12-10',
        uploadDate: '2026-12-10',
        reason: 'Tidak dipakai',
    });
    assert.equal(unchangedRes.skipped, true);
    assert.equal(calls.length, 1);

    // 3. Existing deadline changed -> sends trimmed reason
    const changedRes = await updateContentDeadline(5, {
        currentUploadDate: '2026-12-10',
        uploadDate: '2026-12-15',
        reason: '  Menunggu revisi audio  ',
    });
    assert.equal(changedRes.skipped, false);
    assert.equal(calls.length, 2);
    assert.deepEqual(JSON.parse(calls[1].options.body), {
        upload_date: '2026-12-15',
        reason: 'Menunggu revisi audio',
    });
});

test('mergeWorkflowDeadlineState maps backend deadline_history, keeps non-deadline events, and handles empty or null reason', () => {
    const existing = {
        id: 1,
        upload_date: '2026-11-28',
        archived: false,
        events: [
            { id: 99, field: 'creative_status', from_value: 'Editing', to_value: 'QC', reason: null, actor_name: 'Editor 01', actor_active: true, at: '2026-11-26 09:30 WIB' },
            { id: 1, field: 'upload_date', from_value: null, to_value: '2026-11-28', reason: null, actor_name: 'Lokal Lama', actor_active: true, at: 'lama' },
        ],
    };

    const merged = mergeWorkflowDeadlineState(
        existing,
        {
            upload_date: '2026-12-15',
            archived: false,
            deadline_history: [
                {
                    id: 30,
                    field: 'upload_date',
                    from_value: '2026-12-10',
                    to_value: '2026-12-15',
                    reason: 'Menunggu revisi audio',
                    is_initial: false,
                    user_id: 1,
                    actor_fullname: 'Rina Coordinator',
                    at: '2026-12-03T09:20:00+07:00',
                },
                {
                    id: 29,
                    field: 'upload_date',
                    from_value: null,
                    to_value: '2026-12-10',
                    reason: null,
                    is_initial: true,
                    user_id: 4,
                    actor_fullname: 'Budi Former',
                    actor_is_active: false,
                    at: '2026-12-01T08:00:00+07:00',
                },
            ],
        },
        '2026-12-03',
    );

    assert.equal(merged.upload_date, '2026-12-15');
    assert.equal(merged.deadline_state, 'upcoming');
    assert.equal(merged.events.length, 3);
    assert.equal(merged.events[0].actor_name, 'Rina Coordinator');
    assert.equal(merged.events[0].reason, 'Menunggu revisi audio');
    assert.equal(merged.events[0].at, '2026-12-03 09:20 WIB');
    assert.equal(merged.events[1].from_value, null);
    assert.equal(merged.events[1].reason, null);
    assert.equal(merged.events[1].is_initial, true);
    assert.equal(merged.events[1].actor_name, 'Budi Former');
    assert.equal(merged.events[1].actor_active, false);
    assert.equal(merged.events[2].field, 'creative_status');

    // Empty deadline_history clears stale upload_date events while preserving non-deadline events
    const emptyMerged = mergeWorkflowDeadlineState(existing, { upload_date: null, deadline_history: [] });
    assert.equal(emptyMerged.upload_date, null);
    assert.equal(emptyMerged.deadline_state, 'none');
    assert.equal(emptyMerged.events.length, 1);
    assert.equal(emptyMerged.events[0].field, 'creative_status');

    assert.equal(formatWibTimestamp('2026-12-03T02:20:00Z'), '2026-12-03 09:20 WIB');
    assert.equal(mapDeadlineHistoryItem({ id: 1, to_value: '2026-12-10', actor_fullname: null }).actor_name, 'Pengguna tidak diketahui');
});

test('describeCreateKontenError maps 422 validation/archived, 404, 401/419, and network failures', () => {
    const valErr = describeCreateKontenError({
        status: 422,
        data: {
            message: 'Validasi gagal.',
            errors: {
                upload_date: ['Format deadline harus YYYY-MM-DD.'],
                reason: ['Alasan perubahan deadline wajib diisi.'],
            },
        },
    });
    assert.equal(valErr.kind, 'validation');
    assert.equal(valErr.fields.upload_date, 'Format deadline harus YYYY-MM-DD.');
    assert.equal(valErr.fields.reason, 'Alasan perubahan deadline wajib diisi.');
    assert.equal(valErr.fields.deadline_reason, 'Alasan perubahan deadline wajib diisi.');

    const archivedErr = describeCreateKontenError({
        status: 422,
        data: {
            message: 'Konten sudah diarsipkan dan tidak dapat diubah.',
            errors: { content: ['Konten sudah diarsipkan dan tidak dapat diubah.'] },
        },
    });
    assert.equal(archivedErr.kind, 'validation');
    assert.equal(archivedErr.message, 'Konten sudah diarsipkan dan tidak dapat diubah.');

    assert.equal(describeCreateKontenError({ status: 404, data: {} }).kind, 'not-found');
    assert.equal(describeCreateKontenError({ status: 401, data: {} }).kind, 'session');
    assert.equal(describeCreateKontenError({ status: 419, data: {} }).kind, 'session');
    assert.equal(describeCreateKontenError(new TypeError('Failed to fetch')).kind, 'network');
});
