/**
 * Source of the Kontribusi Platform data for a filter query. The backend dataset exists
 * (PlatformContributionService::transactionMetrics(), FIX-07-BE-01/02) but has no HTTP endpoint yet, so this answers
 * from fixtures/contribution.js in the same shape: Hari Ini → todayContribution, any other preset →
 * crossDayContribution. Once the endpoint exists, replace this function with the API call returning its `data`.
 */

import { crossDayContribution, todayContribution } from './fixtures/contribution';

const copy = (value) => JSON.parse(JSON.stringify(value));

export async function resolveContribution(query) {
    const preset = new URLSearchParams(query).get('preset') ?? 'today';

    return copy(preset === 'today' ? todayContribution : crossDayContribution);
}
