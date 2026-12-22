/**
 * Tampilan dropdown SiMarsel untuk browser tanpa `appearance: base-select` (Firefox, Safari).
 * Chrome/Edge sudah memakai gaya di app.css. `<select>` aslinya tetap menjadi sumber nilai:
 * x-model, @change, disabled, validasi, dan payload tidak berubah.
 */
const GAP = 6;
const MAX_HEIGHT = 256;

/** Posisi daftar pilihan: di bawah tombol, pindah ke atas bila bawahnya sempit. */
export function placeList(button, list, viewport) {
    const below = viewport.height - button.bottom - GAP * 2;
    const above = button.top - GAP * 2;
    const up = below < Math.min(list.height, 160) && above > below;
    const maxHeight = Math.min(MAX_HEIGHT, up ? above : below);
    const width = Math.min(Math.max(button.width, list.width), viewport.width - GAP * 2);

    return {
        left: Math.max(GAP, Math.min(button.left, viewport.width - width - GAP)),
        top: up ? button.top - GAP - Math.min(list.height, maxHeight) : button.bottom + GAP,
        width,
        maxHeight,
    };
}

/** Opsi yang disembunyikan x-show tidak ikut tampil, sama seperti di dropdown bawaan. */
export function isShown(option) {
    return !option.hidden && option.style.display !== 'none';
}

/** Teks label tanpa isi kontrolnya (opsi, tombol pengganti, ikon). */
function labelText(element) {
    const copy = element.cloneNode(true);
    copy.querySelectorAll('select, .ck-select-button, .ck-select-list, svg, [aria-hidden="true"]').forEach((node) => node.remove());

    return copy.textContent.replace(/\s+/g, ' ').trim();
}

export function accessibleName(select, root = document) {
    const labelledBy = (select.getAttribute('aria-labelledby') ?? '').split(/\s+/).map((id) => id && root.getElementById(id)).filter(Boolean);
    const join = (elements) => [...elements].map(labelText).filter(Boolean).join(' ');

    return join(labelledBy) || select.getAttribute('aria-label') || join(select.labels ?? []) || select.title || 'Pilihan';
}

export function enhanceSelect(select) {
    if (select.dataset.ckSelect || select.multiple) return;
    select.dataset.ckSelect = 'on';

    const button = document.createElement('button');
    const text = document.createElement('span');
    const list = document.createElement('div');

    button.type = 'button';
    button.setAttribute('aria-haspopup', 'listbox');
    button.setAttribute('aria-expanded', 'false');
    text.className = 'truncate';
    button.append(text);
    list.className = 'ck-select-list';
    list.setAttribute('popover', 'manual');
    list.setAttribute('role', 'listbox');

    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');
    select.after(button, list);

    let open = false;
    let typed = '';
    let typedTimer;

    const render = () => {
        const current = select.options[select.selectedIndex];
        const name = accessibleName(select);

        // classList.add menulis ulang atribut walau kelasnya sudah ada, dan itu memicu observer terus-menerus.
        if (!select.classList.contains('ck-select-native')) select.classList.add('ck-select-native');
        button.className = [...select.classList].filter((c) => c !== 'ck-select-native' && c !== 'appearance-none').concat('ck-select-button').join(' ');
        // Select ber-`appearance-none` sudah punya ikon panah sendiri di Blade.
        button.classList.toggle('ck-has-icon', select.classList.contains('appearance-none'));
        text.textContent = current?.textContent.trim() ?? '';
        button.disabled = select.disabled;
        button.hidden = select.hidden || select.style.display === 'none';
        button.title = select.title;
        button.setAttribute('aria-label', `${name}: ${text.textContent || 'belum dipilih'}`);
        list.setAttribute('aria-label', name);
        for (const attribute of ['aria-invalid', 'aria-describedby', 'aria-required']) {
            const value = select.getAttribute(attribute);
            if (value === null) button.removeAttribute(attribute);
            else button.setAttribute(attribute, value);
        }
        [...select.options].forEach(watchSelected);
    };

    let queued = false;
    const schedule = () => {
        if (queued) return;
        queued = true;
        queueMicrotask(() => {
            queued = false;
            render();
            if (open) fill();
        });
    };

    // x-model mengubah nilai lewat properti, yang tidak memicu event maupun MutationObserver.
    const watch = (target, property, prototype) => {
        const native = Object.getOwnPropertyDescriptor(prototype, property);
        Object.defineProperty(target, property, {
            configurable: true,
            get: () => native.get.call(target),
            set: (value) => {
                native.set.call(target, value);
                schedule();
            },
        });
    };
    const watched = new WeakSet();
    function watchSelected(option) {
        if (watched.has(option)) return;
        watched.add(option);
        watch(option, 'selected', HTMLOptionElement.prototype);
    }
    watch(select, 'value', HTMLSelectElement.prototype);
    watch(select, 'selectedIndex', HTMLSelectElement.prototype);

    const items = () => [...list.querySelectorAll('[role="option"]:not(:disabled)')];

    function close(focusButton = true) {
        if (!open) return;
        open = false;
        list.hidePopover();
        button.setAttribute('aria-expanded', 'false');
        document.removeEventListener('pointerdown', onOutside, true);
        window.removeEventListener('scroll', onScroll, true);
        window.removeEventListener('resize', position);
        if (focusButton) button.focus();
    }

    function choose(index) {
        const changed = index !== select.selectedIndex;
        select.selectedIndex = index;
        close();
        if (!changed) return;
        select.dispatchEvent(new Event('input', { bubbles: true }));
        select.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function fill() {
        const focusedIndex = document.activeElement?.parentElement === list ? document.activeElement.dataset.index : null;
        list.replaceChildren(
            ...[...select.options].flatMap((option, index) => {
                if (!isShown(option)) return [];
                const item = document.createElement('button');
                item.type = 'button';
                item.dataset.index = String(index);
                item.setAttribute('role', 'option');
                item.setAttribute('aria-selected', String(index === select.selectedIndex));
                item.disabled = option.disabled;
                item.tabIndex = -1;
                item.textContent = option.textContent.trim();
                item.addEventListener('click', (event) => {
                    event.preventDefault();
                    choose(index);
                });
                return item;
            }),
        );
        if (!list.childElementCount) {
            const empty = document.createElement('p');
            empty.textContent = 'Tidak ada pilihan';
            list.append(empty);
        }
        if (focusedIndex !== null) list.querySelector(`[data-index="${focusedIndex}"]`)?.focus();
    }

    function position() {
        list.style.maxHeight = '';
        list.style.width = 'max-content';
        list.style.minWidth = `${button.offsetWidth}px`;
        const place = placeList(button.getBoundingClientRect(), { width: list.offsetWidth, height: list.scrollHeight }, {
            width: document.documentElement.clientWidth,
            height: window.innerHeight,
        });
        list.style.minWidth = '';
        Object.assign(list.style, { left: `${place.left}px`, top: `${place.top}px`, width: `${place.width}px`, maxHeight: `${place.maxHeight}px` });
    }

    const onOutside = (event) => {
        if (!list.contains(event.target) && !button.contains(event.target)) close(false);
    };
    const onScroll = (event) => {
        if (event.target !== list) position();
    };

    function show() {
        if (open || select.disabled) return;
        open = true;
        fill();
        list.showPopover();
        position();
        button.setAttribute('aria-expanded', 'true');
        document.addEventListener('pointerdown', onOutside, true);
        window.addEventListener('scroll', onScroll, true);
        window.addEventListener('resize', position);
        (list.querySelector('[aria-selected="true"]:not(:disabled)') ?? items()[0])?.focus();
    }

    button.addEventListener('click', (event) => {
        event.preventDefault();
        if (open) close();
        else show();
    });
    button.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            show();
        }
    });

    list.addEventListener('keydown', (event) => {
        const all = items();
        const index = all.indexOf(document.activeElement);
        const moves = { ArrowDown: index + 1, ArrowUp: index - 1, Home: 0, End: all.length - 1 };

        if (event.key in moves) {
            event.preventDefault();
            all[Math.max(0, Math.min(all.length - 1, moves[event.key]))]?.focus();
        } else if (event.key === 'Escape') {
            // Hanya daftar ini yang tertutup, bukan modal di belakangnya.
            event.preventDefault();
            event.stopPropagation();
            close();
        } else if (event.key === 'Tab') {
            close();
        } else if (event.key.length === 1 && event.key !== ' ') {
            clearTimeout(typedTimer);
            typed += event.key.toLowerCase();
            typedTimer = setTimeout(() => (typed = ''), 600);
            all.find((item) => item.textContent.toLowerCase().startsWith(typed))?.focus();
        }
    });
    list.addEventListener('focusout', (event) => {
        if (event.relatedTarget && !list.contains(event.relatedTarget) && event.relatedTarget !== button) close(false);
    });

    // Label dan x-ref.focus() masih menunjuk ke <select>.
    select.addEventListener('focus', () => button.focus());
    select.addEventListener('change', schedule);
    select.addEventListener('input', schedule);
    new MutationObserver(schedule).observe(select, { attributes: true, childList: true, characterData: true, subtree: true });

    render();
}

export default function registerSelects(root = document.body) {
    if (window.CSS?.supports('appearance', 'base-select') || !HTMLElement.prototype.showPopover) return;

    const scan = (node) => {
        if (node.nodeType !== Node.ELEMENT_NODE) return;
        if (node.matches('select')) enhanceSelect(node);
        node.querySelectorAll('select').forEach(enhanceSelect);
    };

    scan(root);
    new MutationObserver((mutations) => mutations.forEach((mutation) => mutation.addedNodes.forEach(scan))).observe(root, { childList: true, subtree: true });
}
