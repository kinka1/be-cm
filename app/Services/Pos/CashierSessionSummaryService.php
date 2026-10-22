<?php

namespace App\Services\Pos;

use App\Models\CashierSession;

class CashierSessionSummaryService
{
    /**
     * Cash reconciliation for one session: only paid orders count, and
     * expected cash = opening cash + cash sales + cash in - cash out.
     */
    public function summarize(CashierSession $session): array
    {
        $orders = $session->orders()->where('payment_status', 'paid');
        $cashSales = (float) (clone $orders)->where('payment_method', 'cash')->sum('total_amount');
        $qrisSales = (float) (clone $orders)->where('payment_method', 'qris')->sum('total_amount');
        $transferSales = (float) (clone $orders)->where('payment_method', 'transfer')->sum('total_amount');
        $cashIn = (float) $session->cashMovements()->where('type', 'cash_in')->sum('amount');
        $cashOut = (float) $session->cashMovements()->where('type', 'cash_out')->sum('amount');
        $openingCash = (float) $session->opening_cash;
        $expectedCash = $openingCash + $cashSales + $cashIn - $cashOut;

        return [
            'cashier_session_id' => $session->id,
            'store_id' => $session->store_id,
            'employee_id' => $session->employee_id,
            'status' => $session->status,
            'opened_at' => $session->opened_at,
            'closed_at' => $session->closed_at,
            'opening_cash' => $openingCash,
            'cash_sales' => $cashSales,
            'qris_sales' => $qrisSales,
            'transfer_sales' => $transferSales,
            'cash_in' => $cashIn,
            'cash_out' => $cashOut,
            'expected_cash' => $expectedCash,
            'closing_cash' => $session->closing_cash === null ? null : (float) $session->closing_cash,
            'cash_difference' => $session->cash_difference === null ? null : (float) $session->cash_difference,
            'total_orders' => (clone $orders)->count(),
        ];
    }
}
