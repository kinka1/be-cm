<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesPosContext;
use Tests\TestCase;

class PosOrderListTest extends TestCase
{
    use CreatesPosContext;
    use RefreshDatabase;

    private array $context;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 27)->setTime(10, 0));
        $this->context = $this->posContext();
        Sanctum::actingAs($this->context['user']);

        $this->createOrder('ORD-TODAY', '2026-12-27 08:00:00');
        $this->createOrder('ORD-YESTERDAY', '2026-12-26 21:00:00');
        $this->createOrder('ORD-LAST-MONTH', '2026-11-15 12:00:00');
    }

    // A busy store's full history (16k+ orders) exhausted PHP memory and returned 500.
    public function test_list_without_date_defaults_to_today(): void
    {
        $this->getJson('/api/pos/orders')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.order_number', 'ORD-TODAY');
    }

    public function test_list_with_date_returns_that_day(): void
    {
        $this->getJson('/api/pos/orders?date=2026-12-26')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.order_number', 'ORD-YESTERDAY');
    }

    public function test_search_without_date_still_finds_older_orders(): void
    {
        $this->getJson('/api/pos/orders?search=ORD-LAST-MONTH')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.order_number', 'ORD-LAST-MONTH');
    }

    public function test_paginated_list_without_date_still_returns_all_days(): void
    {
        $this->getJson('/api/pos/orders/paginated')
            ->assertOk()
            ->assertJsonPath('data.total', 3);
    }

    private function createOrder(string $orderNumber, string $orderDate): void
    {
        DB::table('orders')->insert([
            'store_id' => $this->context['store']->id,
            'order_number' => $orderNumber,
            'order_type' => 'takeaway',
            'customer_name' => 'Pelanggan',
            'employee_id' => $this->context['employee']->id,
            'cashier_session_id' => $this->context['session']->id,
            'order_date' => $orderDate,
            'subtotal' => 10000,
            'tax' => 0,
            'discount' => 0,
            'payment_fee' => 0,
            'total_amount' => 10000,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
            'order_status' => 'preparing',
            'created_at' => $orderDate,
            'updated_at' => $orderDate,
        ]);
    }
}
