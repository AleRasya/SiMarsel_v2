/**
 * WAI-ARIA tabs for the promo and Manajemen Konten pages. `id` prefixes the tab and panel ids (`tab-{id}-{key}`, `panel-{id}-{key}`).
 * With `urlParam` the active tab is read from and kept in the query string, so a reload or link opens it again.
 * Panels use x-show, so switching tabs never clears inputs or filters.
 */
export default function promoTabs(id, keys, urlParam = null) {
    const fromUrl = urlParam ? new URLSearchParams(window.location.search).get(urlParam) : null;

    return {
        tab: keys.includes(fromUrl) ? fromUrl : keys[0],

        select(key) {
            if (!keys.includes(key)) return;

            this.tab = key;

            if (typeof window !== 'undefined' && typeof CustomEvent === 'function' && typeof window.dispatchEvent === 'function') {
                window.dispatchEvent(new CustomEvent('promo-tab-changed', { detail: { id, tab: key } }));
            }

            if (!urlParam) return;

            const url = new URL(window.location.href);
            url.searchParams.set(urlParam, key);
            window.history.replaceState(null, '', url);
        },

        /**
         * Arrow-key navigation between tabs.
         */
        move(step) {
            const index = (keys.indexOf(this.tab) + step + keys.length) % keys.length;

            this.focusTab(keys[index]);
        },

        focusTab(key) {
            this.select(key);
            this.$nextTick(() => document.getElementById(`tab-${id}-${this.tab}`)?.focus());
        },

        first() {
            this.focusTab(keys[0]);
        },

        last() {
            this.focusTab(keys[keys.length - 1]);
        },
    };
}
