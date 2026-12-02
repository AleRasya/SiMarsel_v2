import { showToast } from './toast';
import { initLogout } from './logout';

export default function sidebar() {
    let viewport;
    let onViewportChange;
    let onThemeChange;

    return {
        open: false,
        desktop: false,
        ckDarkMode: false,

        init() {
            initLogout();
            viewport = window.matchMedia('(min-width: 1024px)');
            this.desktop = viewport.matches;
            onViewportChange = () => {
                this.desktop = viewport.matches;
                this.open = false;
            };
            viewport.addEventListener('change', onViewportChange);

            this.ckDarkMode = window.localStorage?.getItem('simarsel.createKonten.theme') === 'dark';
            onThemeChange = (event) => {
                this.ckDarkMode = Boolean(event?.detail?.darkMode);
            };
            window.addEventListener?.('creative-desk:theme-changed', onThemeChange);
        },

        destroy() {
            viewport?.removeEventListener('change', onViewportChange);
            if (onThemeChange) {
                window.removeEventListener?.('creative-desk:theme-changed', onThemeChange);
            }
        },

        toggleCreativeDeskTheme() {
            this.ckDarkMode = !this.ckDarkMode;
            const theme = this.ckDarkMode ? 'dark' : 'light';
            window.localStorage?.setItem('simarsel.createKonten.theme', theme);
            document.documentElement.setAttribute('data-ck-theme', theme);
            window.dispatchEvent(new CustomEvent('creative-desk:theme-changed', { detail: { darkMode: this.ckDarkMode } }));
        },

        soon(label) {
            showToast({ type: 'info', title: 'Fitur Belum Tersedia', text: `Menu "${label}" belum dibuat.` });
        },

        locked(label) {
            showToast({ type: 'info', title: 'Akses Terbatas', text: `Anda tidak memiliki akses ke menu "${label}".` });
        },
    };
}
