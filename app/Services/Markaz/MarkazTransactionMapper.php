<?php

namespace App\Services\Markaz;

use App\Exceptions\InvalidMarkazTransactionException;
use App\Models\PromoCode;
use App\Models\Transaction;
use App\Support\PromoCodePayload;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Facades\Validator;

class MarkazTransactionMapper
{
    /** @return array{attributes: array<string, mixed>, paid_at: ?CarbonImmutable} */
    public function map(#[\SensitiveParameter] mixed $row, string $from, string $to): array
    {
        if (! is_array($row) || array_is_list($row)) {
            throw new InvalidMarkazTransactionException('record_shape');
        }

        $rules = [
            'id' => ['required', 'integer', 'min:1', 'max:'.PHP_INT_MAX],
            'customer_id' => ['present', 'nullable', 'integer', 'min:1', 'max:'.PHP_INT_MAX],
            'ref_id' => ['present', 'nullable', 'integer', 'min:1', 'max:'.PHP_INT_MAX],
            'package_id' => ['nullable', 'integer', 'min:1', 'max:'.PHP_INT_MAX],
            'trx_id' => ['required', 'string', 'max:255'],
            'created_at' => ['required', 'string'],
            'paid_date' => ['present', 'nullable', 'string'],
            'status' => ['nullable', 'integer', 'between:0,4'],
            'effective_status' => ['nullable', 'integer', 'between:0,4'],
            'is_claim_coupon' => ['required', 'boolean'],
            'product_type' => ['nullable', 'in:'.Transaction::TYPE_FIRST.','.Transaction::TYPE_RENEWAL],
        ];

        foreach (['nominal', 'net_nominal', 'product_price', 'admin_fee', 'voucher_discount'] as $field) {
            $rules[$field] = ['required', 'numeric', 'regex:/\A-?\d{1,13}(?:\.\d{1,2})?\z/'];
        }

        foreach (['product' => 255, 'payment_method' => 100, 'customer_name' => 255, 'customer_email' => 255, 'customer_phone' => 50] as $field => $length) {
            $rules[$field] = ['nullable', 'string', 'max:'.$length];
        }

        if (Validator::make($row, $rules)->fails()) {
            // Never include Laravel's validation input or source customer data in an exception.
            throw new InvalidMarkazTransactionException('field_validation');
        }

        $created = $this->timestamp($row['created_at']);
        $paid = in_array($row['paid_date'], [null, '', '-'], true) ? null : $this->timestamp($row['paid_date']);

        if ($created->toDateString() < $from || $created->toDateString() > $to) {
            throw new InvalidMarkazTransactionException('created_date_outside_unit');
        }

        $codes = $this->codes($row);
        $attributes = [
            'markaz_transaction_id' => (int) $row['id'],
            'markaz_customer_id' => isset($row['customer_id']) ? (int) $row['customer_id'] : null,
            'markaz_ref_id' => isset($row['ref_id']) ? (int) $row['ref_id'] : null,
            'trx_id' => $row['trx_id'],
            'markaz_created_at' => $created,
            'markaz_paid_at' => $paid,
            'source_status' => isset($row['status']) ? (int) $row['status'] : null,
            'effective_status' => isset($row['effective_status']) ? (int) $row['effective_status'] : null,
            'is_claim_coupon' => (bool) $row['is_claim_coupon'],
            'promo_code' => $codes,
        ];

        if (isset($row['package_id'])) {
            $attributes['markaz_package_id'] = (int) $row['package_id'];
        }

        foreach (['nominal', 'net_nominal', 'product_price', 'admin_fee', 'voucher_discount', 'product', 'product_type', 'payment_method', 'customer_name', 'customer_email', 'customer_phone'] as $field) {
            $attributes[$field] = $row[$field] ?? null;
        }

        return ['attributes' => $attributes, 'paid_at' => $paid];
    }

    private function timestamp(string $value): CarbonImmutable
    {
        foreach (['Y-m-d H:i:s', 'Y-m-d\TH:i:sP'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, $value, new \DateTimeZone('Asia/Jakarta'));
            if ($date !== false && $date->format($format) === $value) {
                return CarbonImmutable::instance($date)->setTimezone('Asia/Jakarta');
            }
        }

        throw new InvalidMarkazTransactionException('invalid_timestamp');
    }

    private function codes(#[\SensitiveParameter] array $row): array
    {
        if (array_key_exists('promo_codes', $row)) {
            $codes = $row['promo_codes'];
            if (! is_array($codes) || ! array_is_list($codes)) {
                return [['invalid_format' => true]];
            }
        } else {
            if (! array_key_exists('promo_code', $row)) {
                throw new InvalidMarkazTransactionException('missing_promo_codes');
            }

            $raw = $row['promo_code'];
            if ($raw !== null && ! is_string($raw)) {
                return [['invalid_format' => true]];
            }
            if ($raw === null || trim($raw) === '') {
                return [];
            }
            $decoded = json_decode($raw, true);
            // Keep malformed JSON as an anomaly, rather than attributing it as a literal code.
            $codes = json_last_error() === JSON_ERROR_NONE ? $decoded : $raw;
            if (is_string($codes) || is_int($codes)) {
                $codes = [$codes];
            }
            if ($codes === null) {
                return [];
            }
            if (! is_array($codes) || ! array_is_list($codes) || str_starts_with(ltrim($raw), '{')) {
                return [['invalid_format' => true]];
            }
            if (json_last_error() !== JSON_ERROR_NONE && in_array(substr(ltrim($raw), 0, 1), ['[', '{'], true)) {
                return [['invalid_format' => true]];
            }
        }

        foreach ($codes as $code) {
            if ($code !== null && ! is_string($code) && ! is_int($code)) {
                return [['invalid_format' => true]];
            }
            if (is_string($code) && mb_strlen($code) > 255) {
                return [['invalid_format' => true]];
            }
        }

        $positions = PromoCodePayload::codesByPosition($codes);
        if ($positions === []) {
            return [];
        }

        $normalized = array_fill(0, array_key_last($positions), null);
        foreach ($positions as $position => $code) {
            $normalizedCode = PromoCode::normalizeCode($code);
            if (mb_strlen($normalizedCode) > 255) {
                return [['invalid_format' => true]];
            }
            $normalized[$position - 1] = $normalizedCode;
        }

        return $normalized;
    }
}
