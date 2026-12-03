import { pieColor } from './chart';
import { formatValue, trendBadge } from '../../format';

/**
 * Rows for the trend table, one per backend row. The change column uses the
 * backend's change_percentage and trend (null for the first row).
 */
export function trendRows(rows, format) {
    return rows.map((row) => ({
        key: row.period_start,
        period: row.label,
        value: formatValue(row.value, format),
        trend: trendBadge(row),
    }));
}

/**
 * Rows for the payment method pie chart and its legend. Colors follow the backend order
 * (largest revenue first) so a method keeps its color when the parameter changes; rows are
 * then sorted by the selected parameter, largest first.
 */
export function paymentMethodRows(methods, { value, share }) {
    return methods
        .map((method, index) => ({
            key: method.name,
            name: method.name,
            color: pieColor(index),
            value: Number(method[value]) || 0,
            percentage: formatValue(method[share] ?? 0, 'percent'),
            transactions: formatValue(method.transactions, 'number'),
            revenue: formatValue(method.revenue, 'currency'),
        }))
        .sort((a, b) => b.value - a.value);
}
