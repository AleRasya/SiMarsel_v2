const MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const MONTHS_SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const pad = (value) => String(value).padStart(2, '0');

export const toIso = (year, month, day) => `${year}-${pad(month + 1)}-${pad(day)}`;

export function parseIso(value) {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value ?? '');
    if (!match) return null;
    const [year, month, day] = [Number(match[1]), Number(match[2]) - 1, Number(match[3])];
    const date = new Date(year, month, day);
    return date.getFullYear() === year && date.getMonth() === month && date.getDate() === day ? { year, month, day } : null;
}

export function formatDisplay(value) {
    const parsed = parseIso(value);
    return parsed ? `${parsed.day} ${MONTHS_SHORT[parsed.month]} ${parsed.year}` : '';
}

/** Minggu dimulai Senin: `lead` = kotak kosong sebelum tanggal 1, `days` = jumlah hari. */
export function monthGrid(year, month) {
    return { lead: (new Date(year, month, 1).getDay() + 6) % 7, days: new Date(year, month + 1, 0).getDate() };
}

export const monthLabel = (year, month) => `${MONTHS[month]} ${year}`;

const PANEL_WIDTH = 280;
const PANEL_HEIGHT = 340;

/** Pemilih satu tanggal. `get`/`set` membaca dan menulis nilai YYYY-MM-DD di komponen induk. */
export default function registerDatePicker(Alpine) {
    Alpine.data('datePicker', ({ get, set, change = () => {} }) => ({
        open: false,
        up: false,
        offset: 0,
        panelWidth: PANEL_WIDTH,
        year: 0,
        month: 0,

        get value() { return get() || ''; },
        get label() { return formatDisplay(this.value); },
        get title() { return monthLabel(this.year, this.month); },
        get grid() { return monthGrid(this.year, this.month); },

        isSelected(day) { return this.value === toIso(this.year, this.month, day); },
        isToday(day) {
            const now = new Date();
            return toIso(now.getFullYear(), now.getMonth(), now.getDate()) === toIso(this.year, this.month, day);
        },

        toggle() {
            if (this.open) return this.close();
            const parsed = parseIso(this.value) ?? { year: new Date().getFullYear(), month: new Date().getMonth() };
            [this.year, this.month] = [parsed.year, parsed.month];
            this.place();
            this.open = true;
            // Di HP panel selalu di bawah field; gulirkan dialog supaya seluruh panel terlihat.
            this.$nextTick(() => this.$refs.panel.scrollIntoView({ block: 'nearest', behavior: 'smooth' }));
        },
        close() { this.open = false; },

        // Panel tetap di dalam dialog (dialog membuat elemen di luarnya inert), jadi arahnya dipilih agar tidak terpotong area scroll.
        place() {
            const trigger = this.$refs.trigger.getBoundingClientRect();
            const scroller = this.$root.closest('.overflow-y-auto')?.getBoundingClientRect()
                ?? { top: 0, bottom: window.innerHeight, left: 0, right: window.innerWidth };
            const below = scroller.bottom - trigger.bottom;
            this.up = window.innerWidth >= 640 && below < PANEL_HEIGHT && trigger.top - scroller.top > below;
            // Panel dijepit ke dalam area scroll (selisih dari kiri kolom), jadi tidak pernah memicu scroll horizontal di HP.
            this.panelWidth = Math.min(PANEL_WIDTH, scroller.right - scroller.left - 24);
            const left = Math.min(Math.max(trigger.left, scroller.left + 12), scroller.right - 12 - this.panelWidth);
            this.offset = Math.round(left - trigger.left);
        },

        shift(step) {
            const next = new Date(this.year, this.month + step, 1);
            [this.year, this.month] = [next.getFullYear(), next.getMonth()];
        },
        pick(day) { this.commit(toIso(this.year, this.month, day)); },
        today() {
            const now = new Date();
            this.commit(toIso(now.getFullYear(), now.getMonth(), now.getDate()));
        },
        clear() { this.commit(''); },
        commit(value) {
            set(value);
            change();
            this.open = false;
            this.$refs.trigger.focus();
        },
    }));
}
