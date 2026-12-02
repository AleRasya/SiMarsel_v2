// Period helpers for the CreativeDesk Dashboard filter. Dates are 'YYYY-MM-DD' strings in WIB;
// the server passes "today" so the browser's own timezone never shifts a day.

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const LONG_MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

export const PRESETS = [
    { value: 'today', label: 'Hari ini' },
    { value: 'last_7_days', label: '7 hari terakhir' },
    { value: 'this_month', label: 'Bulan ini' },
    { value: 'last_month', label: 'Bulan lalu' },
    { value: 'custom', label: 'Pilih tanggal' },
];

const parse = (date) => {
    const [y, m, d] = date.split('-').map(Number);

    return new Date(Date.UTC(y, m - 1, d));
};

const iso = (date) => date.toISOString().slice(0, 10);

export const addDays = (date, days) => {
    const next = parse(date);
    next.setUTCDate(next.getUTCDate() + days);

    return iso(next);
};

const monthStart = (date) => `${date.slice(0, 7)}-01`;

const monthEnd = (date) => {
    const d = parse(monthStart(date));

    return iso(new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + 1, 0)));
};

export function presetRange(preset, today) {
    switch (preset) {
        case 'today':
            return { from: today, to: today };
        case 'last_7_days':
            return { from: addDays(today, -6), to: today };
        case 'last_month': {
            const last = addDays(monthStart(today), -1);

            return { from: monthStart(last), to: last };
        }
        default:
            return { from: monthStart(today), to: monthEnd(today) };
    }
}

export function formatRange(from, to) {
    const a = parse(from);
    const b = parse(to);
    const day = (d) => d.getUTCDate();
    const month = (d) => MONTHS[d.getUTCMonth()];
    const year = (d) => d.getUTCFullYear();

    if (from === to) {
        return `${day(a)} ${month(a)} ${year(a)}`;
    }

    if (year(a) !== year(b)) {
        return `${day(a)} ${month(a)} ${year(a)} - ${day(b)} ${month(b)} ${year(b)}`;
    }

    if (month(a) !== month(b)) {
        return `${day(a)} ${month(a)} - ${day(b)} ${month(b)} ${year(b)}`;
    }

    return `${day(a)}-${day(b)} ${month(b)} ${year(b)}`;
}

export const monthLabel = (month) => `${LONG_MONTHS[Number(month.slice(5, 7)) - 1]} ${month.slice(0, 4)}`;

export function shiftMonth(month, delta) {
    const d = parse(`${month}-01`);

    return iso(new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + delta, 1))).slice(0, 7);
}

// Monday-first grid of a month: leading nulls pad the first week.
export function calendarDays(month) {
    const first = parse(`${month}-01`);
    const lead = (first.getUTCDay() + 6) % 7;
    const days = Number(monthEnd(`${month}-01`).slice(8, 10));

    return [
        ...Array.from({ length: lead }, () => null),
        ...Array.from({ length: days }, (_, i) => `${month}-${String(i + 1).padStart(2, '0')}`),
    ];
}

// A click starts a new range, or closes the open one (in either direction).
export function pickDate({ from, to, picking }, date) {
    if (!picking) {
        return { from: date, to: date, picking: true };
    }

    return date < from ? { from: date, to: from, picking: false } : { from, to: date, picking: false };
}
