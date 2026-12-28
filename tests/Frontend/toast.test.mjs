import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

function createFakeDom() {
    const body = {
        tagName: 'BODY',
        children: [],
        isConnected: true,
        appendChild(node) {
            this.children.push(node);
            node.parentNode = this;
            return node;
        },
        append(...nodes) {
            for (const n of nodes) {
                this.appendChild(n);
            }
        },
    };
    const documentElement = { tagName: 'HTML', isConnected: true };

    const doc = {
        body,
        documentElement,
        activeElement: body,
        createElement(tag) {
            const listeners = new Map();
            const attrs = new Map();
            const node = {
                tagName: tag.toUpperCase(),
                className: '',
                type: '',
                textContent: '',
                innerHTML: '',
                disabled: false,
                parentNode: null,
                children: [],
                get isConnected() {
                    let cur = this;
                    while (cur) {
                        if (cur === body) return true;
                        cur = cur.parentNode;
                    }
                    return false;
                },
                setAttribute(name, value) {
                    attrs.set(name, String(value));
                },
                getAttribute(name) {
                    return attrs.has(name) ? attrs.get(name) : null;
                },
                appendChild(n) {
                    this.children.push(n);
                    n.parentNode = this;
                    return n;
                },
                append(...nodes) {
                    for (const n of nodes) {
                        this.appendChild(n);
                    }
                },
                contains(target) {
                    if (!target) return false;
                    if (target === this) return true;
                    return this.children.some((child) => child.contains?.(target));
                },
                closest() {
                    return null;
                },
                remove() {
                    if (!this.parentNode) return;
                    this.parentNode.children = this.parentNode.children.filter((c) => c !== this);
                    this.parentNode = null;
                    if (this.contains(doc.activeElement)) {
                        doc.activeElement = body;
                    }
                },
                addEventListener(type, fn) {
                    if (!listeners.has(type)) listeners.set(type, []);
                    listeners.get(type).push(fn);
                },
                dispatchEvent(event) {
                    const list = listeners.get(event.type) ?? [];
                    for (const fn of list) {
                        fn(event);
                    }
                },
                focus() {
                    doc.activeElement = this;
                },
            };
            return node;
        },
        querySelector(selector) {
            if (selector === '.toast-stack') {
                return body.children.find((el) => el.className === 'toast-stack') ?? null;
            }
            return null;
        },
        querySelectorAll() {
            const out = [];
            const walk = (node) => {
                for (const child of node.children ?? []) {
                    if (child.tagName === 'BUTTON' && !child.disabled) {
                        out.push(child);
                    }
                    walk(child);
                }
            };
            walk(body);
            return out;
        },
    };

    return { doc, body };
}

async function loadToastModule(doc) {
    const url = new URL('../../resources/js/components/toast.js', import.meta.url);
    const context = vm.createContext({
        document: doc,
        window: {},
        setTimeout,
        clearTimeout,
    });
    const mod = new vm.SourceTextModule(await readFile(url, 'utf8'), { context, identifier: url.href });
    const cssStub = new vm.SourceTextModule('', { context, identifier: 'stub:toast.css' });
    await mod.link((specifier) => {
        if (specifier.endsWith('.css')) {
            return cssStub;
        }
        throw new Error(`Unexpected import: ${specifier}`);
    });
    await mod.evaluate();
    return mod.namespace;
}

test('toast pauses auto-close while focus is inside and resumes on focusout', async () => {
    const { doc, body } = createFakeDom();
    const { showToast } = await loadToastModule(doc);

    const trigger = doc.createElement('button');
    body.appendChild(trigger);
    trigger.focus();

    const toast = showToast({ title: 'Sukses', duration: 60 });
    const closeBtn = toast.children[2];

    // Tab into close button -> pauses timer
    closeBtn.focus();
    toast.dispatchEvent({ type: 'focusin', relatedTarget: trigger });

    await new Promise((r) => setTimeout(r, 100));
    assert.equal(toast.isConnected, true, 'toast must stay open while focus is inside');
    assert.equal(doc.activeElement, closeBtn);

    // Tab back out -> resumes timer and auto-closes without stealing focus back
    trigger.focus();
    toast.dispatchEvent({ type: 'focusout', relatedTarget: trigger });

    await new Promise((r) => setTimeout(r, 100));
    assert.equal(toast.isConnected, false, 'toast auto-closes after focus leaves');
    assert.equal(doc.activeElement, trigger);
});

test('closing toast via keyboard restores focus to origin control or nearest available control', async () => {
    const { doc, body } = createFakeDom();
    const { showToast } = await loadToastModule(doc);

    const originBtn = doc.createElement('button');
    const fallbackBtn = doc.createElement('button');
    body.append(originBtn, fallbackBtn);
    originBtn.focus();

    // Case 1: origin control is still connected -> focus returns to originBtn
    const toast1 = showToast({ title: 'Tersimpan', duration: 0 });
    const close1 = toast1.children[2];
    close1.focus();
    toast1.dispatchEvent({ type: 'focusin', relatedTarget: originBtn });
    close1.dispatchEvent({ type: 'keydown', key: 'Enter' });
    close1.dispatchEvent({ type: 'click', detail: 0 });

    assert.equal(toast1.isConnected, false);
    assert.equal(doc.activeElement, originBtn, 'focus must return to origin control');

    // Case 2: origin control was removed from DOM & first DOM button is hidden (getClientRects = []) -> skips hidden button to visible fallbackBtn
    const hiddenBtn = doc.createElement('button');
    hiddenBtn.getClientRects = () => [];
    body.children.unshift(hiddenBtn);
    hiddenBtn.parentNode = body;

    const toast2 = showToast({ title: 'Terhapus', duration: 0 });
    const close2 = toast2.children[2];
    originBtn.remove();
    close2.focus();
    toast2.dispatchEvent({ type: 'focusin', relatedTarget: null });
    close2.dispatchEvent({ type: 'keydown', key: ' ' });
    close2.dispatchEvent({ type: 'click', detail: 0 });

    assert.equal(toast2.isConnected, false);
    assert.equal(doc.activeElement, fallbackBtn, 'focus must skip hidden elements and fall back to nearest visible control');
});

test('notification toast pauses on hover, supports action CTA textContent, replaces by key, and closes on Escape', async () => {
    const { doc, body } = createFakeDom();
    const docListeners = new Map();
    doc.addEventListener = (type, fn) => {
        if (!docListeners.has(type)) docListeners.set(type, new Set());
        docListeners.get(type).add(fn);
    };
    doc.removeEventListener = (type, fn) => {
        docListeners.get(type)?.delete(fn);
    };
    const emitDocKey = (key) => {
        for (const fn of [...(docListeners.get('keydown') ?? [])]) {
            fn({ key });
        }
    };

    const { showToast } = await loadToastModule(doc);
    const opener = doc.createElement('button');
    body.appendChild(opener);
    opener.focus();

    let clicked = 0;
    const popup1 = showToast({
        variant: 'notification',
        icon: 'user-plus',
        tone: 'primary',
        meta: 'Tasklist · SEO - Artikel · JadiASN',
        title: 'Tugas Baru',
        text: 'Dari Sari Dewi',
        duration: 60,
        dismissOnEscape: true,
        replaceKey: 'notification',
        action: {
            label: 'Lihat tugas',
            onClick: () => { clicked += 1; },
        },
    });

    assert.equal(popup1.className, 'toast toast-notification');
    assert.equal(popup1.parentNode.className, 'toast-stack-notification');
    assert.equal(popup1.children[1].children[0].className, 'toast-meta');

    const reminderPopup = showToast({
        variant: 'notification',
        icon: 'clock',
        tone: 'warning',
        meta: 'Pengingat',
        metaTone: 'warning',
        title: 'Tenggat tugas',
        duration: 0,
    });
    assert.equal(reminderPopup.children[1].children[0].className, 'toast-meta toast-meta-warning');
    assert.equal(reminderPopup.children[1].children[0].textContent, 'Pengingat');
    reminderPopup.remove();

    // Hover pauses auto-close
    popup1.dispatchEvent({ type: 'mouseenter' });
    await new Promise((r) => setTimeout(r, 90));
    assert.equal(popup1.isConnected, true, 'notification popup stays open while hovered');

    popup1.dispatchEvent({ type: 'mouseleave' });
    await new Promise((r) => setTimeout(r, 90));
    assert.equal(popup1.isConnected, false, 'notification popup closes after mouseleave');

    // Action button triggers callback & closes popup; replaceKey removes previous active popup
    const popup2 = showToast({
        variant: 'notification',
        meta: 'CreativeDesk · JadiBUMN',
        title: 'Konten QC',
        duration: 0,
        dismissOnEscape: true,
        replaceKey: 'notification',
        action: {
            label: 'Lihat konten',
            onClick: () => { clicked += 1; },
        },
    });
    const popup3 = showToast({
        variant: 'notification',
        meta: '2 notifikasi baru',
        metaEmphasized: true,
        title: 'Judul Terbaru',
        duration: 0,
        dismissOnEscape: true,
        replaceKey: 'notification',
        action: {
            label: 'Buka notifikasi',
            onClick: () => { clicked += 10; },
        },
    });

    assert.equal(popup2.isConnected, false, 'replaceKey closes prior active notification popup');
    assert.equal(popup3.isConnected, true);

    const actionBtn = popup3.children[1].children[2];
    actionBtn.dispatchEvent({ type: 'click', detail: 1 });
    assert.equal(clicked, 10);
    assert.equal(popup3.isConnected, false);

    // Escape closes popup and restores focus if focus was inside
    const popup4 = showToast({
        variant: 'notification',
        title: 'Revisi diminta',
        duration: 0,
        dismissOnEscape: true,
        replaceKey: 'notification',
    });
    popup4.children[2].focus();
    emitDocKey('Escape');
    assert.equal(popup4.isConnected, false);
    assert.equal(doc.activeElement, opener);
});
