import Alpine from 'alpinejs';
import session from './stores/session';
import sidebar from './components/sidebar';
import registerDialog from './components/dialog';
import registerSelects from './components/select';

window.Alpine = Alpine;

Alpine.store('session', session);
registerDialog(Alpine);
Alpine.data('sidebar', sidebar);

// Start after DOMContentLoaded so page modules can register Alpine.data() first.
document.addEventListener('DOMContentLoaded', () => {
    Alpine.start();
    registerSelects();
});
