import assert from 'node:assert/strict';
import { test } from 'node:test';

function setup({ shown = true } = {}) {
    const windowListeners = {};
    const documentListeners = {};
    globalThis.CustomEvent = class { constructor(type, init) { this.type = type; this.detail = init.detail; } };
    globalThis.window = {
        addEventListener: (type, fn) => { windowListeners[type] = fn; },
        removeEventListener: (type) => { delete windowListeners[type]; },
        dispatchEvent: (event) => windowListeners[event.type]?.(event),
    };
    globalThis.document = {
        hidden: false,
        addEventListener: (type, fn) => { documentListeners[type] = fn; },
        removeEventListener: (type) => { delete documentListeners[type]; },
    };
    let intersect;
    globalThis.IntersectionObserver = class { constructor(fn) { intersect = fn; } observe() {} disconnect() {} };
    const component = { $root: { getClientRects: () => (component.shown ? [{}] : []) }, shown };
    return { component, documentListeners, windowListeners, intersect: (value) => intersect([{ isIntersecting: value }]) };
}

const load = () => import(`../../resources/js/master-data-sync.js?${Math.random()}`);

test('an open panel refreshes when a resource it depends on changes, other resources are ignored', async () => {
    const { notifyMasterDataChanged, syncMasterData } = await load();
    const { component } = setup();
    let refreshed = 0;
    syncMasterData(component, ['divisions'], () => { refreshed++; });

    notifyMasterDataChanged('funnels');
    assert.equal(refreshed, 0);
    notifyMasterDataChanged('accounts', 'divisions');
    assert.equal(refreshed, 1);
});

test('a hidden panel waits and refreshes once when it is shown', async () => {
    const { notifyMasterDataChanged, syncMasterData } = await load();
    const { component, intersect } = setup({ shown: false });
    let refreshed = 0;
    syncMasterData(component, ['divisions'], () => { refreshed++; });

    notifyMasterDataChanged('divisions');
    assert.equal(refreshed, 0);
    component.shown = true;
    intersect(true);
    assert.equal(refreshed, 1);
    intersect(true);
    assert.equal(refreshed, 1, 'a fresh panel is not reloaded every time it scrolls into view');
});

test('returning to the browser tab refreshes the panel, but not while the tab is hidden', async () => {
    const { syncMasterData } = await load();
    const { component, documentListeners } = setup();
    let refreshed = 0;
    syncMasterData(component, [], () => { refreshed++; });

    document.hidden = true;
    documentListeners.visibilitychange();
    assert.equal(refreshed, 0);
    document.hidden = false;
    documentListeners.visibilitychange();
    assert.equal(refreshed, 1);
});

test('the returned function removes the listeners', async () => {
    const { notifyMasterDataChanged, syncMasterData } = await load();
    const { component, documentListeners } = setup();
    let refreshed = 0;
    const stop = syncMasterData(component, ['divisions'], () => { refreshed++; });
    stop();

    notifyMasterDataChanged('divisions');
    assert.equal(documentListeners.visibilitychange, undefined);
    assert.equal(refreshed, 0);
});
