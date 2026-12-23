import '../../css/components/toast.css';

const ICONS = {
    success: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5" /></svg>',
    info: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M12 11v5M12 8h.01" /></svg>',
    error: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M12 8v5M12 16h.01" /></svg>',
    bell: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9a6 6 0 0 1 12 0c0 6 2.5 7.5 2.5 7.5h-17S6 15 6 9zM10 20a2 2 0 0 0 4 0" /></svg>',
    'user-plus': '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 19v-1a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v1M9 10a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19 8v6M16 11h6" /></svg>',
    'user-minus': '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 19v-1a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v1M9 10a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM16 11h6" /></svg>',
    pencil: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16v4zM13.5 6.5l4 4" /></svg>',
    clipboard: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 4h6v3H9zM7 5H5v16h14V5h-2M9 14l2 2 4-4" /></svg>',
    video: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h10a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2zM16 11l5-3v8l-5-3" /></svg>',
    clock: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 7v5l3 2" /></svg>',
    alert: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 9v4M12 17h.01M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z" /></svg>',
    check: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12l5 5L20 7" /></svg>',
    message: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v11H9l-5 4V5z" /></svg>',
};

const VALID_TONES = new Set(['primary', 'danger', 'warning', 'info', 'success', 'muted']);
const activeByKey = new Map();

function getStack(variant = 'default') {
    const className = variant === 'notification' ? 'toast-stack-notification' : 'toast-stack';
    let stack = document.querySelector(`.${className}`);

    if (!stack) {
        stack = document.createElement('div');
        stack.className = className;
        stack.setAttribute('role', 'status');
        stack.setAttribute('aria-live', 'polite');
        document.body.appendChild(stack);
    }

    return stack;
}

function isFocusable(el) {
    if (!el || !el.isConnected || el === document.body || el === document.documentElement) {
        return false;
    }
    if (el.disabled || el.getAttribute?.('aria-disabled') === 'true') {
        return false;
    }
    if (el.closest?.('[hidden], [aria-hidden="true"]')) {
        return false;
    }
    if (typeof el.getClientRects === 'function' && el.getClientRects().length === 0) {
        return false;
    }
    if (typeof window !== 'undefined' && typeof window.getComputedStyle === 'function') {
        const style = window.getComputedStyle(el);
        if (style.display === 'none' || style.visibility === 'hidden') {
            return false;
        }
    }
    return typeof el.focus === 'function';
}

function findFallbackFocusTarget(stack) {
    if (typeof document.querySelectorAll !== 'function') {
        return null;
    }
    const selector = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
    const candidates = document.querySelectorAll(selector);
    for (const el of candidates) {
        if ((!stack || !stack.contains(el)) && isFocusable(el)) {
            return el;
        }
    }
    return null;
}

function restoreFocus(preferred, stack) {
    const target = isFocusable(preferred) ? preferred : findFallbackFocusTarget(stack);
    if (target) {
        try {
            target.focus({ preventScroll: true });
        } catch {
            target.focus();
        }
    }
}

export function showToast({
    title,
    text = '',
    duration = 3500,
    type = 'success',
    variant = 'default',
    icon = null,
    tone = 'primary',
    meta = '',
    metaEmphasized = false,
    action = null,
    dismissOnEscape = false,
    replaceKey = null,
}) {
    if (replaceKey && activeByKey.has(replaceKey)) {
        activeByKey.get(replaceKey)(false);
    }

    const isNotification = variant === 'notification';
    const stack = getStack(variant);
    const initialActive = typeof document !== 'undefined' ? document.activeElement : null;
    let returnFocusTo = !stack.contains(initialActive) && isFocusable(initialActive) ? initialActive : null;

    const toast = document.createElement('div');
    toast.className = isNotification ? 'toast toast-notification' : (type === 'info' || type === 'error' ? `toast toast-${type}` : 'toast');
    if (!isNotification && type === 'error') {
        toast.setAttribute('role', 'alert');
    }

    const iconEl = document.createElement('span');
    iconEl.className = isNotification
        ? `toast-icon toast-tone-${VALID_TONES.has(tone) ? tone : 'primary'}`
        : 'toast-icon';
    iconEl.innerHTML = isNotification
        ? (Object.hasOwn(ICONS, icon) ? ICONS[icon] : ICONS.bell)
        : (Object.hasOwn(ICONS, type) ? ICONS[type] : ICONS.success);

    const body = document.createElement('div');

    if (isNotification && meta) {
        const metaEl = document.createElement('p');
        metaEl.className = metaEmphasized ? 'toast-meta toast-meta-emphasized' : 'toast-meta';
        metaEl.textContent = meta;
        body.appendChild(metaEl);
    }

    const titleEl = document.createElement('p');
    titleEl.className = 'toast-title';
    titleEl.textContent = title;
    body.appendChild(titleEl);

    if (text) {
        const textEl = document.createElement('p');
        textEl.className = 'toast-text';
        textEl.textContent = text;
        body.appendChild(textEl);
    }

    let timerId = null;
    let focusInside = false;
    let hovered = false;
    let closed = false;
    let lastInteractionKeyboard = false;

    const clearTimer = () => {
        if (timerId !== null) {
            clearTimeout(timerId);
            timerId = null;
        }
    };

    const onDocKeydown = (event) => {
        if (event.key !== 'Escape') {
            return;
        }
        const hadFocus = toast.contains(document.activeElement);
        closeToast(hadFocus);
    };

    const closeToast = (shouldRestoreFocus = false) => {
        if (closed) {
            return;
        }
        closed = true;
        clearTimer();
        if (dismissOnEscape && typeof document?.removeEventListener === 'function') {
            document.removeEventListener('keydown', onDocKeydown);
        }
        if (replaceKey && activeByKey.get(replaceKey) === closeToast) {
            activeByKey.delete(replaceKey);
        }
        toast.remove();
        if (shouldRestoreFocus) {
            restoreFocus(returnFocusTo, stack);
        }
    };

    const scheduleClose = () => {
        clearTimer();
        if (duration > 0 && !focusInside && !hovered && !closed) {
            timerId = setTimeout(() => closeToast(false), duration);
        }
    };

    if (action?.label) {
        const actionEl = document.createElement('button');
        actionEl.type = 'button';
        actionEl.className = 'toast-action';
        actionEl.textContent = action.label;
        actionEl.addEventListener('click', () => {
            closeToast(false);
            action.onClick?.();
        });
        body.appendChild(actionEl);
    }

    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'toast-close';
    close.setAttribute('aria-label', isNotification ? 'Tutup' : 'Tutup notifikasi');
    close.textContent = '×';
    close.addEventListener('pointerdown', () => {
        lastInteractionKeyboard = false;
    });
    close.addEventListener('mousedown', () => {
        lastInteractionKeyboard = false;
    });
    close.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' || event.key === ' ') {
            lastInteractionKeyboard = true;
        }
    });
    close.addEventListener('click', (event) => {
        const viaKeyboard = lastInteractionKeyboard || event.detail === 0;
        lastInteractionKeyboard = false;
        closeToast(viaKeyboard);
    });

    toast.addEventListener('mouseenter', () => {
        hovered = true;
        clearTimer();
    });

    toast.addEventListener('mouseleave', () => {
        hovered = false;
        scheduleClose();
    });

    toast.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            event.stopPropagation?.();
            closeToast(true);
        }
    });

    toast.addEventListener('focusin', (event) => {
        focusInside = true;
        clearTimer();
        if (event.relatedTarget && !stack.contains(event.relatedTarget) && isFocusable(event.relatedTarget)) {
            returnFocusTo = event.relatedTarget;
        }
    });

    toast.addEventListener('focusout', (event) => {
        if (event.relatedTarget && toast.contains(event.relatedTarget)) {
            return;
        }
        focusInside = false;
        scheduleClose();
    });

    if (dismissOnEscape && typeof document?.addEventListener === 'function') {
        document.addEventListener('keydown', onDocKeydown);
    }

    if (replaceKey) {
        activeByKey.set(replaceKey, closeToast);
    }

    toast.append(iconEl, body, close);
    stack.appendChild(toast);
    scheduleClose();

    return toast;
}
