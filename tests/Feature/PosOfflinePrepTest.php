<?php

namespace Tests\Feature;

use App\Models\CashierSession;
use App\Models\Employee;
use App\Models\PosCart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesPosContext;
use Tests\TestCase;

class PosOfflinePrepTest extends TestCase
{
    use CreatesPosContext;
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite extension is not available in this PHP environment.');
        }

        parent::setUp();
    }

    public function test_cart_list_keeps_items_whose_product_was_soft_deleted(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $cart = $this->cartWith($context, quantity: 2);
        $context['product']->delete();

        $this->getJson('/api/pos/carts?store_id='.$context['store']->id)
            ->assertOk()
            ->assertJsonPath('data.0.id', $cart->id)
            ->assertJsonPath('data.0.items.0.product_name', 'Americano')
            ->assertJsonPath('data.0.items.0.unit_price', 10000)
            ->assertJsonPath('data.0.items.0.subtotal', 20000)
            ->assertJsonPath('data.0.items.0.product.deleted_at', fn ($value) => $value !== null);
    }

    public function test_checkout_of_a_cart_with_a_deleted_product_is_refused_with_a_message(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $cart = $this->cartWith($context, quantity: 1);
        $context['product']->delete();

        $this->postJson("/api/pos/carts/{$cart->id}/checkout", [
            'order_type' => 'dine_in_cashier',
            'payment_method' => 'cash',
            'amount_paid' => 20000,
            'idempotency_key' => 'deleted-product',
        ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Produk tidak ditemukan pada toko yang dipilih');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_current_session_is_the_logged_in_employees_own(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $other = Employee::query()->create([
            'store_id' => $context['store']->id,
            'full_name' => 'Operator B',
            'email' => 'operatorb'.uniqid().'@example.com',
            'join_date' => now()->toDateString(),
            'role_id' => $context['role']->id,
            'status' => 'active',
        ]);
        CashierSession::query()->create([
            'store_id' => $context['store']->id,
            'employee_id' => $other->id,
            'opened_by' => $other->id,
            'opening_cash' => 100000,
            'status' => 'open',
            'opened_at' => now()->addHour(),
        ]);

        $this->getJson('/api/pos/cashier-sessions/current?store_id='.$context['store']->id)
            ->assertOk()
            ->assertJsonPath('data.id', $context['session']->id);
    }

    private function cartWith(array $context, int $quantity): PosCart
    {
        $cart = PosCart::query()->create([
            'user_id' => $context['user']->id,
            'store_id' => $context['store']->id,
            'name' => 'Meja 01',
            'status' => 'active',
        ]);
        $cart->items()->create([
            'item_type' => 'menu',
            'product_id' => $context['product']->id,
            'quantity' => $quantity,
        ]);

        return $cart;
    }
}
