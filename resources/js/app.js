import Alpine from 'alpinejs';
import session from './stores/session';
import notifications from './stores/notifications';
import sidebar from './components/sidebar';
import registerDialog from './components/dialog';
import registerFailures from './failures';
import registerEmpties from './empties';
import registerSelects from './components/select';
import registerDatePicker from './components/date-picker';

window.Alpine = Alpine;

Alpine.store('session', session);
Alpine.store('notifications', notifications);
registerDialog(Alpine);
registerDatePicker(Alpine);
registerFailures(Alpine);
registerEmpties(Alpine);
Alpine.data('sidebar', sidebar);

// Start after DOMContentLoaded so page modules can register Alpine.data() first.
document.addEventListener('DOMContentLoaded', () => {
    Alpine.start();
    registerSelects();
});
