<?php

namespace App\Enums;

/**
 * The stored data a dashboard_snapshots row and its completeness flag describe.
 */
enum DashboardDataset: string
{
    /** Checkout metrics by created date and payment metrics by paid date. */
    case Transactions = 'transactions';

    /** Per-payment-method values recorded after a complete transaction sync. */
    case PaymentMethods = 'payment_methods';

    /** Cumulative downloader totals per covered date. */
    case Downloaders = 'downloaders';
}
