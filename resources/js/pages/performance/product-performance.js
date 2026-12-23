import { errorMessage } from '../../http';
import { createRequestTracker } from './filter';
import { resolveProductPerformance } from './product-performance-source';
import {
    DEFAULT_SORT,
    EMPTY_MESSAGE,
    PRODUCT_PERFORMANCE_COLUMNS,
    PRODUCT_SORTS,
    noMatchMessage,
    paginationOf,
    productPerformanceRows,
} from './product-performance-table';

/**
 * Performa Produk (FIX-11-FE-01): eight columns with the platform under each product, search and sort above the
 * table, pagination under it, and a detail button per product (Rincian Total and Rincian Tidak Berhasil).
 *
 * The global filter (`performance-filter`) reloads the table. The search and the page are state of this table:
 * they, and the sort, only reload GET /api/performance/products, never the global filter or another section.
 *
 * `resolve(query, controls)` returns `data` of GET /api/performance/products (./product-performance-source).
 */
export default function performanceProductPerformance({ resolve = resolveProductPerformance } = {}) {
    const track = createRequestTracker();

    return {
        productColumns: PRODUCT_PERFORMANCE_COLUMNS,
        productSorts: PRODUCT_SORTS,

        productQuery: null,
        products: null,
        productLoading: true,
        productError: '',
        productOpenDetails: [],

        productSearch: '',
        productRequestedSearch: '',
        productSort: DEFAULT_SORT,
        productPage: 1,

        get productRows() {
            return productPerformanceRows(this.products?.rows);
        },

        get productPagination() {
            return paginationOf(this.products?.pagination);
        },

        /** The backend message: no transaction for the filter, or the active period data is not available yet. */
        get productEmptyMessage() {
            return this.products?.message || EMPTY_MESSAGE;
        },

        /** The search the backend answered with no row, from its `query.search`. */
        get productNoMatchMessage() {
            return noMatchMessage(this.products?.query?.search ?? this.productRequestedSearch);
        },

        get productState() {
            if (this.productError) return 'error';
            if (this.products === null) return 'loading';
            if (this.products.is_empty || this.products.message) return 'empty';

            return this.productRows.length === 0 ? 'no-match' : 'ready';
        },

        /** The table controls sent with the global filter query. */
        get productControls() {
            return { search: this.productRequestedSearch, sort: this.productSort, page: this.productPage };
        },

        isProductDetailOpen(key) {
            return this.productOpenDetails.includes(key);
        },

        toggleProductDetail(key) {
            this.productOpenDetails = this.isProductDetailOpen(key)
                ? this.productOpenDetails.filter((open) => open !== key)
                : [...this.productOpenDetails, key];
        },

        applyProductFilter(query) {
            this.productQuery = query;
            this.productPage = 1;
            this.loadProducts();
        },

        /** Runs the typed search on the first page; the same search does not reload. */
        searchProducts() {
            const search = this.productSearch.trim();
            if (search === this.productRequestedSearch) return;

            this.productRequestedSearch = search;
            this.productPage = 1;
            this.loadProducts();
        },

        clearProductSearch() {
            this.productSearch = '';
            this.searchProducts();
        },

        sortProducts(sort) {
            if (sort === this.productSort) return;

            this.productSort = sort;
            this.productPage = 1;
            this.loadProducts();
        },

        goToProductPage(page) {
            const target = Math.min(Math.max(page, 1), this.productPagination.last);
            if (target === this.productPage) return;

            this.productPage = target;
            this.loadProducts();
        },

        /** Coba Lagi: the same filter, search, sort and page. */
        retryProducts() {
            this.loadProducts();
        },

        async loadProducts() {
            if (this.productQuery === null) return;

            const isCurrent = track();
            this.productLoading = true;
            this.productError = '';
            this.productOpenDetails = [];

            try {
                const data = await resolve(this.productQuery, this.productControls);
                if (!isCurrent()) return;

                const { total, current_page: currentPage, last_page: lastPage } = data?.pagination ?? {};
                if (total > 0 && lastPage >= 1 && currentPage > lastPage && this.productPage > lastPage) {
                    this.productPage = lastPage;
                    await this.loadProducts();
                    return;
                }

                this.products = data;
            } catch (error) {
                if (!isCurrent()) return;

                // Drop the previous rows so they are not read as the result of this filter.
                this.products = null;
                this.productError = errorMessage(error, 'Performa produk belum bisa ditampilkan.');
            } finally {
                if (isCurrent()) this.productLoading = false;
            }
        },
    };
}
