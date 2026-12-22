// Keeps panels that show the same master data in step with each other.
// A save broadcasts what changed. An open panel refreshes at once, a hidden one when it is shown again,
// and returning to the browser tab refreshes everything another tab may have changed.
const EVENT = 'master-data-changed';

export function notifyMasterDataChanged(...resources) {
    if (typeof window !== 'undefined') window.dispatchEvent(new CustomEvent(EVENT, { detail: resources }));
}

/**
 * @param component Alpine component; its `$root` decides whether the panel is on screen.
 * @param resources Names this panel depends on; `refresh` runs when another panel reports one of them.
 * @param refresh   Reloads the panel in place, keeping filters and valid selections.
 * @returns         A function that removes the listeners.
 */
export function syncMasterData(component, resources, refresh) {
    let stale = false;
    const shown = () => (component.$root?.getClientRects().length ?? 0) > 0;
    const run = () => { stale = false; return refresh(); };
    const refreshWhenShown = () => { if (shown()) run(); else stale = true; };

    const onChange = (event) => { if (event.detail.some((resource) => resources.includes(resource))) refreshWhenShown(); };
    const onReturn = () => { if (!document.hidden) refreshWhenShown(); };
    const observer = typeof IntersectionObserver === 'undefined'
        ? null
        : new IntersectionObserver((entries) => { if (stale && entries.some((entry) => entry.isIntersecting)) run(); });

    window.addEventListener(EVENT, onChange);
    document.addEventListener('visibilitychange', onReturn);
    if (component.$root) observer?.observe(component.$root);

    return () => {
        window.removeEventListener(EVENT, onChange);
        document.removeEventListener('visibilitychange', onReturn);
        observer?.disconnect();
    };
}
