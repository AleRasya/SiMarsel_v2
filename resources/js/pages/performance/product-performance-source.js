/**
 * Source of the Performa Produk table for a global filter query and the table controls: `data` of
 * GET /api/performance/products (FIX-11-BE-01, docs/api/product-performance.md). The Dashboard path only; the
 * legacy Products endpoints are never called.
 */

import { fetchProductPerformance } from './api';

export async function resolveProductPerformance(query, controls, fetch = fetchProductPerformance) {
    const { data } = await fetch(query, controls);

    return data ?? null;
}
