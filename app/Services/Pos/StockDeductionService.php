<?php

namespace App\Services\Pos;

use App\Models\Order;
use App\Models\Recipe;
use App\Models\StockTransaction;
use Carbon\CarbonInterface;

class StockDeductionService
{
    /**
     * @param  CarbonInterface|null  $at  when the sale happened; defaults to now (offline sync passes the tablet's sale time)
     */
    public function deduct(Order $order, ?CarbonInterface $at = null): void
    {
        $order->loadMissing('details.product');

        foreach ($order->details as $detail) {
            if (($detail->item_type ?: 'menu') === 'custom' || !$detail->product_id) {
                continue;
            }

            $recipes = Recipe::query()->where('product_id', $detail->product_id)->get();

            if ($recipes->isEmpty()) {
                $this->createTransaction($order, $detail->product_id, (float) $detail->quantity, $at);
                continue;
            }

            foreach ($recipes as $recipe) {
                $this->createTransaction($order, $recipe->ingredient_id, (float) $recipe->quantity_needed * (float) $detail->quantity, $at);
            }
        }
    }

    private function createTransaction(Order $order, int $productId, float $quantity, ?CarbonInterface $at): void
    {
        StockTransaction::create([
            'store_id' => $order->store_id,
            'product_id' => $productId,
            'transaction_type' => 'out',
            'quantity' => $quantity,
            'reference_type' => 'sale',
            'reference_id' => $order->id,
            'employee_id' => $order->employee_id,
            'notes' => "Auto deduct from paid order {$order->order_number}",
            'transaction_date' => $at ?? now(),
            'created_at' => now(),
        ]);
    }
}
