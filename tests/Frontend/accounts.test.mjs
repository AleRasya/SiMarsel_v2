import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import vm from 'node:vm';

async function fixture(http = async () => ({ data: [] }), sessionUser = { id: 1, role: { code_role: 'MGR' } }) {
    let factory;
    const context = vm.createContext({});
    const mocks = {
        alpinejs: { default: { data: (_name, value) => { factory = value; } } },
        '../../components/toast': { showToast() {} },
        '../../master-data-sync': { notifyMasterDataChanged() {}, syncMasterData: () => () => {} },
        '../../http': { http, LOAD_FAILED: 'Data belum bisa ditampilkan.', loadErrorMessage: (error) => ((error, fallback) => error.data?.message ?? fallback)(error, 'Data belum bisa ditampilkan.'), errorMessage: (error, fallback) => error.data?.message ?? fallback, validationErrors: ({ data }) => data.errors },
    };
    const module = new vm.SourceTextModule(await readFile(new URL('../../resources/js/pages/settings/accounts.js', import.meta.url), 'utf8'), { context });
    await module.link((specifier) => new vm.SyntheticModule(Object.keys(mocks[specifier]), function () {
        for (const [key, value] of Object.entries(mocks[specifier])) this.setExport(key, value);
    }, { context }));
    await module.evaluate();
    return Object.assign(factory([{ id: 1, code_role: 'ADM' }, { id: 2, code_role: 'MGR' }, { id: 3, code_role: 'EMP' }], [], true), {
        $store: { session: { user: sessionUser } },
        $nextTick: (callback) => callback(),
    });
}

const users = [
    { id: 1, fullname: 'Manager', username: 'manager', role: { code_role: 'MGR' }, division: null },
    { id: 2, fullname: 'Staff', username: 'staff', role: { code_role: 'EMP' }, division: { code_division: 'SLS', name: 'Sales' } },
];

test('unassigned and named division filters combine with search without changing global totals', async () => {
    const page = await fixture();
    page.users = users;
    page.filterDivision = '__unassigned__';
    assert.equal(page.filteredUsers.length, 1);
    assert.equal(page.filteredUsers[0].id, 1);
    page.search = 'staff';
    assert.equal(page.filteredUsers.length, 0);
    page.filterDivision = 'SLS';
    page.search = 'sales';
    assert.equal(page.filteredUsers[0].id, 2);
    assert.equal(page.accountSummary.total, 2);
    page.resetFilters();
    assert.equal(page.filteredUsers.length, 2);
});

test('server validation focuses the correct create/edit field and retains entered data', async () => {
    const page = await fixture(async () => { throw { status: 422, data: { errors: { username: 'Username sudah digunakan.' } } }; });
    const focused = [];
    page.$root = { querySelector: (selector) => ({ focus: () => focused.push(selector) }) };
    page.openCreate();
    page.draft.username = 'existing';
    await page.submitCreate();
    assert.equal(page.modal, 'create');
    assert.equal(page.draft.username, 'existing');
    assert.equal(focused.at(-1), '#create-username');
    await page.openEdit(users[1]);
    await page.submitEdit();
    assert.equal(page.modal, 'edit');
    assert.equal(focused.at(-1), '#edit-username');
});

test('editing self omits role and unchanged password; rejected deletion preserves confirmation', async () => {
    const page = await fixture(async () => { throw { status: 409, data: { message: 'Akun memiliki riwayat tugas.' } }; });
    await page.openEdit(users[0]);
    const payload = page.payload(page.form, { isEdit: true });
    assert.equal('role_id' in payload, false);
    assert.equal('password' in payload, false);
    page.closeModal();
    page.openDelete(users[0]);
    assert.equal(page.modal, null);
    page.openDelete(users[1]);
    await page.confirmDelete();
    assert.equal(page.modal, 'delete');
    assert.equal(page.deletingUser.id, 2);
    assert.equal(page.formError, 'Akun memiliki riwayat tugas.');
});

test('failed loading remains distinct from a successfully loaded empty list and can retry', async () => {
    let fail = true;
    const page = await fixture(async () => {
        if (fail) throw { status: 500 };
        return { data: [] };
    });
    await page.fetchUsers();
    assert.equal(page.loaded, false);
    assert.equal(page.loadError, 'Data belum bisa ditampilkan.');
    fail = false;
    await page.fetchUsers();
    assert.equal(page.loaded, true);
    assert.equal(page.loadError, '');
    assert.equal(page.accountSummary.total, 0);
});

test('unchanged forms close directly; edits require confirmation and reverting restores direct close', async () => {
    const page = await fixture();
    page.openCreate();
    assert.equal(page.hasUnsavedChanges, false);
    page.requestClose();
    assert.equal(page.modal, null);
    page.openCreate();
    page.draft.fullname = 'New colleague';
    page.requestClose();
    assert.equal(page.modal, 'create');
    assert.equal(page.discardConfirmation, true);
    assert.equal(page.draft.fullname, 'New colleague');
    // Continue editing leaves all input intact, then explicitly discard.
    page.discardConfirmation = false;
    assert.equal(page.draft.fullname, 'New colleague');
    page.requestClose();
    page.closeModal();
    assert.equal(page.modal, null);
    assert.equal(page.discardConfirmation, false);
    page.openCreate();
    assert.equal(page.draft.fullname, '');
    page.draft.role_id = String(page.draft.role_id);
    assert.equal(page.hasUnsavedChanges, false, 'select value type changes alone are not edits');
    page.closeModal();
    await page.openEdit(users[1]);
    page.form.fullname = 'Updated';
    page.requestClose();
    assert.equal(page.discardConfirmation, true);
    page.discardConfirmation = false;
    page.form.fullname = users[1].fullname;
    assert.equal(page.hasUnsavedChanges, false);
    page.requestClose();
    assert.equal(page.modal, null);
});

test('pending create/save cannot open discard confirmation or close the form', async () => {
    const page = await fixture();
    page.openCreate();
    page.draft.username = 'new.staff';
    page.creating = true;
    page.requestClose();
    page.closeModal();
    assert.equal(page.modal, 'create');
    assert.equal(page.discardConfirmation, false);
    page.creating = false;
    page.closeModal();
    await page.openEdit(users[1]);
    page.form.password = 'new-password';
    page.saving = true;
    page.requestClose();
    page.closeModal();
    assert.equal(page.modal, 'edit');
    assert.equal(page.discardConfirmation, false);
});

test('successful saves bypass discard confirmation and update global role counts', async () => {
    let calls = 0;
    const page = await fixture(async (url, options) => {
        if (url === '/api/divisions') return { data: [] };
        calls++;
        return { data: { ...users[1], fullname: options.body.fullname, role: { code_role: 'MGR', name: 'Manager' } } };
    });
    page.users = [...users];
    await page.openEdit(users[1]);
    page.form.fullname = 'New Manager';
    page.form.role_id = 1;
    assert.equal(page.hasUnsavedChanges, true);
    await page.submitEdit();
    assert.equal(calls, 1);
    assert.equal(page.modal, null);
    assert.equal(page.discardConfirmation, false);
    assert.equal(page.users[1].fullname, 'New Manager');
    assert.equal(page.accountSummary.total, 2);
    assert.equal(page.accountSummary.roleCounts.MGR, 2);
    assert.equal(page.accountSummary.roleCounts.EMP, 0);
});

test('manager cannot edit or delete admin accounts and cannot assign admin role, while admin can', async () => {
    const adminUser = { id: 10, fullname: 'Admin', username: 'admin', role: { code_role: 'ADM' }, division: null };
    const otherAdmin = { id: 11, fullname: 'Admin 2', username: 'admin2', role: { code_role: 'ADM' }, division: null };

    const managerPage = await fixture(undefined, { id: 1, role: { code_role: 'MGR' } });
    managerPage.users = [adminUser, ...users];

    assert.deepEqual(managerPage.assignableRoles.map((r) => r.code_role), ['MGR', 'EMP']);
    assert.equal(managerPage.accountSummary.roleCounts.ADM, 1);
    assert.equal(managerPage.canEdit(adminUser), false);
    assert.equal(managerPage.canDelete(adminUser), false);
    assert.equal(managerPage.canEdit(users[1]), true);
    assert.equal(managerPage.canDelete(users[1]), true);

    await managerPage.openEdit(adminUser);
    assert.equal(managerPage.modal, null);
    managerPage.openDelete(adminUser);
    assert.equal(managerPage.modal, null);

    const adminPage = await fixture(undefined, { id: 10, role: { code_role: 'ADM' } });
    assert.deepEqual(adminPage.assignableRoles.map((r) => r.code_role), ['ADM', 'MGR', 'EMP']);
    assert.equal(adminPage.canEdit(adminUser), true);
    assert.equal(adminPage.canDelete(adminUser), false);
    assert.equal(adminPage.canEdit(otherAdmin), true);
    assert.equal(adminPage.canDelete(otherAdmin), true);
});

test('status filter combines with search, keeps overall totals, and follows saved changes', async () => {
    const rows = Array.from({ length: 11 }, (_, i) => ({ id: i + 1, fullname: `User ${i + 1}`, username: `user${i + 1}`, is_active: i !== 10, role: { code_role: 'EMP' }, division: null }));
    const page = await fixture(async (url) => (url === '/api/divisions' ? { data: [] } : { data: { ...rows[10], is_active: true } }));
    page.users = rows;
    const counts = () => [page.accountSummary.total, page.accountSummary.active, page.accountSummary.inactive];

    assert.deepEqual(counts(), [11, 10, 1]);
    page.filterStatus = 'inactive';
    assert.equal(page.filteredUsers.length, 1);
    page.search = 'user2';
    assert.equal(page.filteredUsers.length, 0);
    page.search = '';
    page.filterStatus = 'active';
    assert.equal(page.filteredUsers.length, 10);
    assert.deepEqual(counts(), [11, 10, 1]);

    await page.openEdit({ ...rows[10] });
    await page.submitEdit();
    assert.equal(page.filteredUsers.length, 11);
    assert.deepEqual(counts(), [11, 11, 0]);

    page.resetFilters();
    assert.equal(page.filterStatus, '');
});

test('opening edit loads the latest divisions and only sends division_id when changed', async () => {
    const ayu = { id: 3, fullname: 'Ayu', username: 'ayu', role: { code_role: 'EMP' }, division: { code_division: 'FIN', name: 'Finance' } };
    const finance = { id: 9, code_division: 'FIN', name: 'Finance' };
    const sales = { id: 2, code_division: 'SLS', name: 'Sales' };
    const page = await fixture(async (url) => (url === '/api/divisions' ? { data: [sales, finance] } : { data: {} }));

    await page.openEdit(ayu);
    assert.equal(page.form.division_id, 9);
    assert.equal(page.editDivisionUnresolved, false);
    page.form.fullname = 'Ayu Lestari';
    assert.equal('division_id' in page.payload(page.form, { isEdit: true }), false);
    page.form.division_id = '';
    assert.equal(page.payload(page.form, { isEdit: true }).division_id, null);
    page.form.division_id = 2;
    assert.equal(page.payload(page.form, { isEdit: true }).division_id, 2);
});

test('unresolved current division is preserved when the fresh option list cannot be read', async () => {
    const ayu = { id: 3, fullname: 'Ayu', username: 'ayu', role: { code_role: 'EMP' }, division: { code_division: 'FIN', name: 'Finance' } };
    const page = await fixture(async () => { throw { status: 500, data: { message: 'Server error.' } }; });

    await page.openEdit(ayu);
    assert.equal(page.modal, 'edit');
    assert.equal(page.form.division_id, '__unresolved__');
    assert.equal(page.editDivisionUnresolved, true);
    assert.match(page.divisionNotice, /Finance/);
    assert.equal('division_id' in page.payload(page.form, { isEdit: true }), false);
});

test('deleted division chosen on edit is rejected on the division field', async () => {
    const ayu = { id: 3, fullname: 'Ayu', username: 'ayu', role: { code_role: 'EMP' }, division: { code_division: 'SLS', name: 'Sales' } };
    const page = await fixture(async (url, options) => {
        if (url === '/api/divisions') return { data: [{ id: 2, code_division: 'SLS', name: 'Sales' }] };
        assert.equal(options.method, 'PUT');
        assert.equal(options.body.division_id, 7);
        throw { status: 422, data: { errors: { division_id: 'Divisi tidak ditemukan.' } } };
    });
    const focused = [];
    page.$root = { querySelector: (selector) => ({ focus: () => focused.push(selector) }) };

    await page.openEdit(ayu);
    page.form.division_id = 7;
    await page.submitEdit();
    assert.equal(page.modal, 'edit');
    assert.equal(page.errors.division_id, 'Divisi tidak ditemukan.');
    assert.equal(focused.at(-1), '#edit-division_id');
});
