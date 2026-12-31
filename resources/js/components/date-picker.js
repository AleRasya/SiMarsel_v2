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

export function parseMonth(value) {
    const match = /^(\d{4})-(\d{2})$/.exec(value ?? '');
    return match && Number(match[2]) >= 1 && Number(match[2]) <= 12 ? { year: Number(match[1]), month: Number(match[2]) - 1 } : null;
}

export const formatMonth = (value) => {
    const parsed = parseMonth(value);
    return parsed ? monthLabel(parsed.year, parsed.month) : '';
};

export const YEAR_MIN = 1000;
export const YEAR_MAX = 9999;
const YEAR_PAGE = 12;

/** Halaman 12 tahun yang memuat `year` (awal halaman kelipatan 12), dijepit ke rentang 4 digit. */
export const yearPageStart = (year) => Math.min(Math.max(Math.floor(year / YEAR_PAGE) * YEAR_PAGE, YEAR_MIN), YEAR_MAX - YEAR_PAGE + 1);
export const yearsOfPage = (start) => Array.from({ length: YEAR_PAGE }, (_, index) => start + index);

const PANEL_WIDTH = 280;
// Di HP sel tanggal 40px (area sentuh), jadi panel sedikit lebih lebar.
const PANEL_WIDTH_TOUCH = 320;
const PANEL_HEIGHT = 340;

/** Pemilih tanggal (YYYY-MM-DD), bulan (YYYY-MM), atau tahun (YYYY) sesuai `mode`. `get`/`set` membaca dan menulis nilainya di komponen induk. */
export default function registerDatePicker(Alpine) {
    Alpine.data('datePicker', ({ get, set, change = () => {}, mode = 'day', mobileUp = false, inline = false }) => ({
        mode,
        view: mode,
        pageStart: 0,
        monthsShort: MONTHS_SHORT,
        open: false,
        up: false,
        offset: 0,
        panelWidth: PANEL_WIDTH,
        year: 0,
        month: 0,

        // Panel `inline` (dalam popover filter) ikut mengalir di bawah field di layar lebar, jadi tidak menutupi tombol aksi di bawahnya.
        get flow() { return inline && window.innerWidth >= 640; },
        get value() { return get() || ''; },
        get label() {
            if (this.mode === 'month') return formatMonth(this.value);
            return this.mode === 'year' ? (/^\d{4}$/.test(this.value) ? this.value : '') : formatDisplay(this.value);
        },
        get title() {
            if (this.view === 'year') return `${this.pageStart} - ${this.pageStart + YEAR_PAGE - 1}`;
            return this.view === 'month' ? String(this.year) : monthLabel(this.year, this.month);
        },
        get grid() { return monthGrid(this.year, this.month); },
        get years() { return yearsOfPage(this.pageStart); },
        get todayLabel() { return { day: 'Hari ini', month: 'Bulan ini', year: 'Tahun ini' }[this.mode]; },
        get clearLabel() { return { day: 'Hapus tanggal', month: 'Hapus bulan', year: 'Hapus tahun' }[this.mode]; },
        get prevLabel() { return { day: 'Bulan sebelumnya', month: 'Tahun sebelumnya', year: '12 tahun sebelumnya' }[this.view]; },
        get nextLabel() { return { day: 'Bulan berikutnya', month: 'Tahun berikutnya', year: '12 tahun berikutnya' }[this.view]; },

        isMonthSelected(index) { return this.value.slice(0, 7) === `${this.year}-${pad(index + 1)}`; },
        isThisMonth(index) { const now = new Date(); return now.getFullYear() === this.year && now.getMonth() === index; },
        isYearSelected(year) { return this.value.slice(0, 4) === String(year); },
        isThisYear(year) { return new Date().getFullYear() === year; },

        isSelected(day) { return this.value === toIso(this.year, this.month, day); },
        isToday(day) {
            const now = new Date();
            return toIso(now.getFullYear(), now.getMonth(), now.getDate()) === toIso(this.year, this.month, day);
        },

        toggle() {
            if (this.open) return this.close();
            const parsed = (this.mode === 'year' ? { year: Number(this.value), month: 0 } : (this.mode === 'month' ? parseMonth(this.value) : parseIso(this.value)));
            const anchor = parsed?.year >= YEAR_MIN ? parsed : { year: new Date().getFullYear(), month: new Date().getMonth() };
            [this.year, this.month] = [anchor.year, anchor.month];
            this.view = this.mode;
            this.pageStart = yearPageStart(this.year);
            this.place();
            this.open = true;
            // Di HP panel selalu di bawah field; gulirkan dialog supaya seluruh panel terlihat.
            if (!this.up) this.$nextTick(() => this.$refs.panel.scrollIntoView({ block: 'nearest', behavior: 'smooth' }));
        },
        close() { this.open = false; },

        // Panel tetap di dalam dialog (dialog membuat elemen di luarnya inert), jadi arahnya dipilih agar tidak terpotong area scroll.
        place() {
            const trigger = this.$refs.trigger.getBoundingClientRect();
            const scroller = this.$root.closest('.overflow-y-auto')?.getBoundingClientRect()
                ?? { top: 0, bottom: window.innerHeight, left: 0, right: window.innerWidth };
            const below = scroller.bottom - trigger.bottom;
            // Di HP panel turun (dialog digulir) kecuali `mobileUp`, untuk field yang berada di lembar bawah layar.
            this.up = window.innerWidth < 640 ? mobileUp : below < PANEL_HEIGHT && trigger.top - scroller.top > below;
            // Panel dijepit ke dalam area scroll (selisih dari kiri kolom), jadi tidak pernah memicu scroll horizontal di HP.
            this.panelWidth = Math.min(window.innerWidth < 640 ? PANEL_WIDTH_TOUCH : PANEL_WIDTH, scroller.right - scroller.left - 24);
            const left = Math.min(Math.max(trigger.left, scroller.left + 12), scroller.right - 12 - this.panelWidth);
            this.offset = Math.round(left - trigger.left);
        },

        shift(step) {
            if (this.view === 'year') {
                this.pageStart = yearPageStart(this.pageStart + step * YEAR_PAGE);
                return;
            }
            if (this.view === 'month') {
                this.year = Math.min(Math.max(this.year + step, YEAR_MIN), YEAR_MAX);
                return;
            }
            const next = new Date(this.year, this.month + step, 1);
            [this.year, this.month] = [next.getFullYear(), next.getMonth()];
        },
        // Klik judul panel: tanggal -> pilih bulan -> pilih tahun.
        zoomOut() {
            if (this.view === 'day') this.view = 'month';
            else if (this.view === 'month') { this.pageStart = yearPageStart(this.year); this.view = 'year'; }
        },
        pickMonth(index) {
            if (this.mode === 'month') return this.commit(`${this.year}-${pad(index + 1)}`);
            this.month = index;
            this.view = 'day';
        },
        pickYear(year) {
            if (this.mode === 'year') return this.commit(String(year));
            this.year = year;
            this.view = 'month';
        },
        pick(day) { this.commit(toIso(this.year, this.month, day)); },
        today() {
            const now = new Date();
            if (this.mode === 'year') return this.commit(String(now.getFullYear()));
            if (this.mode === 'month') return this.commit(`${now.getFullYear()}-${pad(now.getMonth() + 1)}`);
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
