/**
 * Source of the Metode Pembayaran table for a filter query: the `method_comparison` part of
 * GET /api/performance/payment-methods (FIX-10-BE-01, docs/api/payment-methods.md). It is null when the request has
 * no `preset`.
 */

import { fetchPaymentMethods } from './api';

export async function resolvePaymentMethod(query, fetch = fetchPaymentMethods) {
    const { data } = await fetch(query);

    return data?.method_comparison ?? null;
}
