import { fetchPlatformTransactionMetrics } from './api';

export async function resolveContribution(query) {
    const { data } = await fetchPlatformTransactionMetrics(query);

    return data;
}
