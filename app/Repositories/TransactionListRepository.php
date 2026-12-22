<?php

namespace App\Repositories;

use App\Enums\TransactionDateBasis;
use App\Models\PromoCode;
use App\Models\Transaction;
use App\Support\PromoCodePayload;
use App\Support\TransactionList\TransactionListFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * The rows of Daftar Transaksi (FIX-13-BE-01). query() is the one base query of the list and of its export
 * (FIX-14-BE-02): the list paginates it, the export reads it without a page limit, so both select the same rows
 * in the same stable order.
 */
class TransactionListRepository
{
    /**
     * One row per checkout: buyer rows only (a group member points at its buyer with markaz_ref_id), and only rows
     * the transaction dates contract can read (a Markaz identity and creation time). Claims stay in the list.
     * Sorted newest first on the active date basis, with the local id as the stable tie-break.
     *
     * @return Builder<Transaction>
     */
    public function query(TransactionListFilter $filter): Builder
    {
        $query = $this->mainQuery($filter)
            ->with('platform:id,slug,name')
            ->select('transactions.*')
            ->selectSub(fn (QueryBuilder $members) => $members
                ->from('transactions as members')
                ->selectRaw('COUNT(*)')
                ->whereColumn('members.platform_id', 'transactions.platform_id')
                ->whereColumn('members.markaz_ref_id', 'transactions.markaz_transaction_id')
                ->whereColumn('members.id', '!=', 'transactions.id'), 'group_member_count')
            ->when($filter->search !== null, fn (Builder $query) => $this->search($query, $filter->search, $filter->searchContact))
            ->when($filter->filtersStatus(), fn (Builder $query) => $query->where(fn (Builder $status) => $status
                ->when($filter->statuses !== [], fn (Builder $known) => $known->whereRaw(
                    Transaction::REPORT_STATUS_EXPRESSION.' IN ('.implode(', ', array_fill(0, count($filter->statuses), '?')).')',
                    array_map(fn ($status) => $status->value, $filter->statuses),
                ))
                ->when($filter->withUnavailableStatus, fn (Builder $unknown) => $unknown->orWhereRaw(Transaction::REPORT_STATUS_EXPRESSION.' IS NULL'))))
            ->when($filter->products !== [], fn (Builder $query) => $query->whereIn('transactions.product', $filter->products))
            ->when($filter->paymentMethods !== [], fn (Builder $query) => $query->whereIn(
                DB::raw("LOWER(TRIM(COALESCE(transactions.payment_method, '')))"),
                array_map(fn (string $method) => mb_strtolower(trim($method)), $filter->paymentMethods),
            ))
            ->when($filter->productTypes !== [], fn (Builder $query) => $query->whereIn('transactions.product_type', $filter->productTypes))
            ->when($filter->promoCodes !== [] || $filter->promo !== null, fn (Builder $query) => $query->where('transactions.promo_code_anomaly', false))
            ->when($filter->promoCodes !== [], fn (Builder $query) => $query->where(
                $this->promoEntries($query)->whereIn(DB::raw($this->normalizedPromoEntry($query)), array_map(PromoCode::normalizeCode(...), $filter->promoCodes)),
                '>',
                0,
            ))
            ->when($filter->promo === TransactionListFilter::PROMO_WITH, fn (Builder $query) => $query->where($this->promoEntries($query), '>', 0))
            ->when($filter->promo === TransactionListFilter::PROMO_WITHOUT, fn (Builder $query) => $query->where($this->promoEntries($query), '=', 0));

        return $filter->dateBasis === TransactionDateBasis::Paid
            ? $query->orderByDesc('transactions.paid_date')->orderByDesc('transactions.paid_time')->orderByDesc('transactions.id')
            : $query->orderByDesc('transactions.markaz_created_at')->orderByDesc('transactions.id');
    }

    /**
     * The values the Filter Lainnya options can take within the main period and platforms of the date basis.
     *
     * @return array{products: list<string>, payment_methods: list<string>, product_types: list<string>, promo_codes: list<string>}
     */
    public function options(TransactionListFilter $filter): array
    {
        $base = fn () => $this->mainQuery($filter)->toBase();
        $distinct = fn (string $column) => $base()
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->map(fn ($value) => (string) $value)
            ->all();

        $promoCodes = $base()
            ->where('transactions.promo_code_anomaly', false)
            ->whereNotNull('transactions.promo_code')
            ->distinct()
            ->pluck('transactions.promo_code')
            ->flatMap(fn (string $payload) => PromoCodePayload::codesByPosition(json_decode($payload, true)) ?? [])
            ->map(PromoCode::normalizeCode(...))
            ->unique()
            ->sort()
            ->values()
            ->all();

        return [
            'products' => $distinct('transactions.product'),
            'payment_methods' => $base()
                ->whereRaw("TRIM(COALESCE(transactions.payment_method, '')) != ''")
                ->groupByRaw('LOWER(TRIM(transactions.payment_method))')
                ->selectRaw('MIN(TRIM(transactions.payment_method)) as name')
                ->orderBy('name')
                ->pluck('name')
                ->all(),
            'product_types' => $distinct('transactions.product_type'),
            'promo_codes' => $promoCodes,
        ];
    }

    /**
     * Group member rows of a buyer: the same platform and a markaz_ref_id equal to the buyer's markaz_transaction_id.
     *
     * @return Builder<Transaction>
     */
    public function groupMembers(Transaction $buyer): Builder
    {
        return Transaction::query()
            ->where('platform_id', $buyer->platform_id)
            ->where('markaz_ref_id', $buyer->markaz_transaction_id)
            ->whereKeyNot($buyer->id)
            ->orderBy('markaz_transaction_id');
    }

    /**
     * The buyer row of a group member, on the same platform.
     */
    public function groupBuyer(Transaction $member): ?Transaction
    {
        return Transaction::query()
            ->where('platform_id', $member->platform_id)
            ->where('markaz_transaction_id', $member->markaz_ref_id)
            ->first();
    }

    /**
     * The main Dashboard filter (platforms and period on the active date basis) on the buyer rows.
     *
     * @return Builder<Transaction>
     */
    private function mainQuery(TransactionListFilter $filter): Builder
    {
        $paid = $filter->dateBasis === TransactionDateBasis::Paid;

        return Transaction::query()
            ->whereIn('transactions.platform_id', $filter->platformIds)
            ->buyerRows()
            ->whereNotNull('transactions.markaz_transaction_id')
            ->whereNotNull('transactions.markaz_created_at')
            ->where(function (Builder $period) use ($filter, $paid) {
                foreach ($filter->ranges as [$from, $to]) {
                    $period->orWhere(fn (Builder $range) => $paid
                        ? $range->where('transactions.paid_date', '>=', $from->toDateString())
                            ->where('transactions.paid_date', '<', $to->addDay()->toDateString())
                        : $range->where('transactions.markaz_created_at', '>=', $from->startOfDay()->format('Y-m-d H:i:s'))
                            ->where('transactions.markaz_created_at', '<', $to->addDay()->startOfDay()->format('Y-m-d H:i:s')));
                }
            });
    }

    /**
     * @param  Builder<Transaction>  $query
     */
    private function search(Builder $query, string $search, bool $searchContact = false): void
    {
        $term = '%'.self::escapeLike($search).'%';

        $query->where(function (Builder $fields) use ($term, $searchContact) {
            $fields
                ->whereRaw("transactions.trx_id LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("transactions.customer_name LIKE ? ESCAPE '!'", [$term]);

            if ($searchContact) {
                $fields
                    ->orWhereRaw("transactions.customer_email LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("transactions.customer_phone LIKE ? ESCAPE '!'", [$term]);
            }
        });
    }

    /**
     * Expand the stored list for exact element matches. Older rows can contain a plain code or a JSON list
     * encoded inside a JSON string, so unwrap those before expanding the list.
     *
     * @param  Builder<Transaction>  $query
     */
    private function promoEntries(Builder $query): QueryBuilder
    {
        $connection = $query->getConnection();
        $column = 'transactions.promo_code';
        $sqlite = $connection->getDriverName() === 'sqlite';
        $scalar = $sqlite ? "json_extract({$column}, '$')" : "JSON_UNQUOTE({$column})";
        $list = "CASE
            WHEN UPPER(JSON_TYPE({$column})) = 'ARRAY' THEN {$column}
            WHEN UPPER(JSON_TYPE({$column})) IN ('OBJECT', 'NULL') OR {$column} IS NULL THEN '[]'
            WHEN TRIM({$scalar}) = 'null' THEN '[]'
            WHEN SUBSTR(LTRIM({$scalar}), 1, 1) = '[' THEN
                CASE WHEN JSON_VALID({$scalar}) THEN {$scalar} ELSE '[]' END
            WHEN SUBSTR(LTRIM({$scalar}), 1, 1) = '{' THEN '[]'
            ELSE JSON_ARRAY({$scalar})
        END";

        // A scalar count keeps JSON_TABLE tied to the current row on MySQL.
        $entries = $connection->query()->selectRaw('COUNT(*)');
        if ($sqlite) {
            $entries->fromRaw("json_each({$list}) AS promo_entries")
                ->whereIn('promo_entries.type', ['text', 'integer']);
        } else {
            $entries->fromRaw("JSON_TABLE({$list}, '$[*]' COLUMNS (value VARCHAR(255) PATH '$' NULL ON ERROR)) AS promo_entries");
        }

        return $entries->whereRaw("TRIM(promo_entries.value) <> ''");
    }

    private function normalizedPromoEntry(Builder $query): string
    {
        $normalized = 'UPPER(TRIM(promo_entries.value))';

        if (in_array($query->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return "CONVERT({$normalized} USING utf8mb4) COLLATE utf8mb4_bin";
        }

        return $normalized;
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }
}
