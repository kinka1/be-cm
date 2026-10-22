<?php

namespace App\Services\Pos;

use App\Models\Order;
use RuntimeException;

class OrderNumberGenerator
{
    /**
     * Same format as CreateCashierOrderService, plus a uniqueness check because one
     * sync batch can create several orders within the same second.
     */
    public function generate(): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $number = 'ORD-'.now()->format('YmdHis').'-'.random_int(1000, 9999);

            if (! Order::query()->where('order_number', $number)->exists()) {
                return $number;
            }
        }

        throw new RuntimeException('Gagal membuat nomor order unik.');
    }
}
