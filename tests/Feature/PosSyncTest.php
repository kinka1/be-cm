<?php

namespace Tests\Feature;

use App\Models\CashierSession;
use App\Models\Category;
use App\Models\Employee;
use App\Models\PosModifier;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\Pos\Sync\OrderHandler;
use App\Services\Pos\Sync\SyncContext;
use App\Services\Pos\Sync\SyncEntryHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\Concerns\CreatesPosContext;
use Tests\TestCase;

class PosSyncTest extends TestCase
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

    public function test_session_open_creates_session_with_tablet_time(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $context['session']->update(['status' => 'closed', 'closed_at' => now()]);
        $entry = $this->sessionOpenEntry($context, (string) Str::uuid());

        $first = $this->sync($context, [$entry])->assertOk();

        $first->assertJsonPath('status', 'sukses')
            ->assertJsonPath('data.results.0.local_id', $entry['local_id'])
            ->assertJsonPath('data.results.0.status', 'ok')
            ->assertJsonPath('data.results.0.duplicate', false);
        $session = CashierSession::query()->where('client_id', $entry['local_id'])->firstOrFail();
        $this->assertSame($session->id, $first->json('data.results.0.server_id'));
        $this->assertDatabaseHas('cashier_sessions', [
            'id' => $session->id,
            'store_id' => $context['store']->id,
            'employee_id' => $context['employee']->id,
            'status' => 'open',
            'opened_at' => '2026-10-11 08:00:00',
        ]);

        $this->sync($context, [$entry])
            ->assertJsonPath('data.results.0.status', 'ok')
            ->assertJsonPath('data.results.0.duplicate', true)
            ->assertJsonPath('data.results.0.server_id', $session->id);
        $this->assertSame(1, CashierSession::query()->where('client_id', $entry['local_id'])->count());
    }

    public function test_session_open_is_rejected_while_another_session_is_open(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);

        $this->sync($context, [$this->sessionOpenEntry($context, (string) Str::uuid())])
            ->assertJsonPath('data.results.0.status', 'rejected')
            ->assertJsonPath('data.results.0.code', 'session_conflict')
            ->assertJsonPath('data.results.0.message', 'Masih ada sesi kasir lain yang terbuka untuk karyawan ini di toko ini.');
    }

    public function test_session_open_rejects_employee_outside_store(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $otherStore = Store::query()->create(['store_name' => 'Other', 'code' => 'OTHER'.uniqid(), 'is_active' => true]);
        $outsider = Employee::query()->create([
            'store_id' => $otherStore->id,
            'full_name' => 'Outsider',
            'email' => 'outsider'.uniqid().'@example.com',
            'join_date' => now()->toDateString(),
            'role_id' => $context['role']->id,
            'status' => 'active',
        ]);
        $entry = $this->sessionOpenEntry($context, (string) Str::uuid());
        $entry['payload']['employee_id'] = $outsider->id;

        $this->sync($context, [$entry])
            ->assertJsonPath('data.results.0.status', 'rejected')
            ->assertJsonPath('data.results.0.code', 'employee_not_in_store');
    }

    public function test_session_open_rejects_store_mismatch(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $otherStore = Store::query()->create(['store_name' => 'Other', 'code' => 'OTHER'.uniqid(), 'is_active' => true]);
        $entry = $this->sessionOpenEntry($context, (string) Str::uuid());
        $entry['payload']['store_id'] = $otherStore->id;

        $this->sync($context, [$entry])
            ->assertJsonPath('data.results.0.status', 'rejected')
            ->assertJsonPath('data.results.0.code', 'store_mismatch');
    }

    public function test_store_without_access_is_forbidden(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $other = Store::query()->create(['store_name' => 'Other', 'code' => 'OTHER'.uniqid(), 'is_active' => true]);

        $this->postJson('/api/pos/sync', ['store_id' => $other->id, 'entries' => [$this->orderEntry($context)]])
            ->assertForbidden()
            ->assertJsonPath('message', 'tidak memiliki akses ke toko ini');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_sync_accepts_an_accessible_store_that_is_not_the_current_store(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $other = $this->secondStoreFor($context);

        $this->sync($other, [$this->orderEntry($other)])
            ->assertOk()
            ->assertJsonPath('data.results.0.status', 'ok');

        $this->assertDatabaseHas('orders', [
            'store_id' => $other['store']->id,
            'cashier_session_id' => $other['session']->id,
        ]);
        $this->assertSame($context['store']->id, $context['user']->fresh()->current_store_id);
    }

    public function test_validation_error_shows_only_the_first_message(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);

        $this->sync($context, [
            ['local_id' => 'bukan-uuid-1', 'type' => 'order', 'payload' => ['x' => 1]],
            ['local_id' => 'bukan-uuid-2', 'type' => 'order', 'payload' => ['x' => 1]],
        ])
            ->assertStatus(422)
            ->assertExactJson(['status' => 'gagal', 'message' => 'local_id harus berupa UUID.', 'data' => null]);
    }

    public function test_every_request_rule_has_an_indonesian_message(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $uuid = (string) Str::uuid();

        $cases = [
            'entries harus berupa daftar.' => 'bukan-daftar',
            'Jenis entri wajib diisi.' => [['local_id' => $uuid, 'payload' => ['x' => 1]]],
            'payload harus berupa objek.' => [['local_id' => $uuid, 'type' => 'order', 'payload' => 'x']],
        ];

        foreach ($cases as $message => $entries) {
            $this->postJson('/api/pos/sync', ['store_id' => $context['store']->id, 'entries' => $entries])
                ->assertStatus(422)
                ->assertJsonPath('message', $message);
        }
    }

    public function test_more_than_twenty_entries_is_invalid(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $entries = array_map(fn () => $this->orderEntry($context), range(1, 21));

        $this->sync($context, $entries)->assertStatus(422)->assertJsonPath('status', 'gagal');
    }

    public function test_user_without_employee_gets_422(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs(User::factory()->create());

        $this->sync($context, [$this->sessionOpenEntry($context, (string) Str::uuid())])
            ->assertStatus(422)
            ->assertJsonPath('status', 'gagal')
            ->assertJsonPath('message', 'user belum terhubung ke employee');
    }

    public function test_order_entry_creates_paid_order_with_tablet_prices(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);

        $response = $this->sync($context, [$this->orderEntry($context, unitPrice: 12000)])->assertOk();

        $response->assertJsonPath('data.results.0.status', 'ok')
            ->assertJsonPath('data.results.0.duplicate', false)
            ->assertJsonPath('data.results.0.price_mismatch', true);
        $this->assertStringStartsWith('ORD-', $response->json('data.results.0.order_number'));
        $this->assertDatabaseHas('orders', [
            'client_order_number' => 'T1-261011-0001',
            'cashier_session_id' => $context['session']->id,
            'subtotal' => 24000,
            'total_amount' => 24000,
            'payment_status' => 'paid',
            'order_status' => 'preparing',
            'order_date' => '2026-10-11 08:10:00',
            'price_mismatch' => true,
        ]);
        $this->assertDatabaseHas('order_details', ['item_name' => 'Americano', 'unit_price' => 12000, 'quantity' => 2]);
        $this->assertDatabaseHas('payments', ['amount_paid' => 50000, 'change_amount' => 26000, 'payment_status' => 'success']);
    }

    public function test_same_local_id_twice_creates_one_order(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $entry = $this->orderEntry($context);

        $first = $this->sync($context, [$entry])->assertOk();
        $second = $this->sync($context, [$entry])->assertOk();

        $this->assertDatabaseCount('orders', 1);
        $second->assertJsonPath('data.results.0.status', 'ok')->assertJsonPath('data.results.0.duplicate', true);
        $this->assertSame($first->json('data.results.0.server_id'), $second->json('data.results.0.server_id'));
        $this->assertSame($first->json('data.results.0.order_number'), $second->json('data.results.0.order_number'));
    }

    public function test_reused_local_id_with_different_payload_is_rejected(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $entry = $this->orderEntry($context);
        $this->sync($context, [$entry])->assertOk();

        $changed = $this->orderEntry($context, unitPrice: 15000, localId: $entry['local_id']);
        $this->sync($context, [$changed])
            ->assertJsonPath('data.results.0.status', 'rejected')
            ->assertJsonPath('data.results.0.code', 'local_id_reused');
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_rejected_entry_does_not_block_the_next_one(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $bad = $this->orderEntry($context, productId: 999999);
        $good = $this->orderEntry($context);

        $this->sync($context, [$bad, $good])
            ->assertJsonPath('data.results.0.status', 'rejected')
            ->assertJsonPath('data.results.0.code', 'product_not_found')
            ->assertJsonPath('data.results.0.message', 'Produk tidak ditemukan di toko ini: 999999.')
            ->assertJsonPath('data.results.1.status', 'ok');
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_inconsistent_totals_are_rejected(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $entry = $this->orderEntry($context);
        $entry['payload']['total'] = 1000;

        $this->sync($context, [$entry])
            ->assertJsonPath('data.results.0.status', 'rejected')
            ->assertJsonPath('data.results.0.code', 'invalid_totals');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_order_is_accepted_even_when_stock_is_short(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        Product::query()->whereKey($context['product']->id)->update(['current_stock' => 0]);

        $this->sync($context, [$this->orderEntry($context)])->assertJsonPath('data.results.0.status', 'ok');

        $this->assertDatabaseHas('stock_transactions', [
            'product_id' => $context['product']->id,
            'transaction_type' => 'out',
            'reference_type' => 'sale',
            'quantity' => 2,
        ]);
    }

    public function test_offline_order_for_a_soft_deleted_product_is_accepted(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $context['product']->delete();

        $this->sync($context, [$this->orderEntry($context)])
            ->assertJsonPath('data.results.0.status', 'ok');

        $this->assertDatabaseHas('order_details', ['product_id' => $context['product']->id]);
    }

    public function test_stock_transaction_uses_the_sale_time(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);

        $this->sync($context, [$this->orderEntry($context)])->assertJsonPath('data.results.0.status', 'ok');

        $this->assertDatabaseHas('stock_transactions', [
            'product_id' => $context['product']->id,
            'transaction_date' => '2026-10-11 08:10:00',
        ]);
    }

    public function test_session_open_then_order_in_the_same_batch(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $context['session']->update(['status' => 'closed', 'closed_at' => now()]);
        $sessionLocalId = (string) Str::uuid();

        $response = $this->sync($context, [
            $this->sessionOpenEntry($context, $sessionLocalId),
            $this->orderEntry($context, sessionLocalId: $sessionLocalId, sessionServerId: null),
        ])->assertOk();

        $response->assertJsonPath('data.results.0.status', 'ok')->assertJsonPath('data.results.1.status', 'ok');
        $session = CashierSession::query()->where('client_id', $sessionLocalId)->firstOrFail();
        $this->assertDatabaseHas('orders', ['cashier_session_id' => $session->id]);
    }

    public function test_order_for_unknown_session_asks_for_retry(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);

        $this->sync($context, [$this->orderEntry($context, sessionLocalId: (string) Str::uuid(), sessionServerId: null)])
            ->assertJsonPath('data.results.0.status', 'retry')
            ->assertJsonPath('data.results.0.code', 'session_unknown');
        $this->assertDatabaseCount('pos_sync_entries', 0);
    }

    public function test_order_into_closed_session_is_rejected(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $context['session']->update(['status' => 'closed', 'closed_at' => now()]);

        $this->sync($context, [$this->orderEntry($context)])
            ->assertJsonPath('data.results.0.status', 'rejected')
            ->assertJsonPath('data.results.0.code', 'session_closed');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_foreign_store_modifier_is_kept_as_snapshot_without_link(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $otherStore = Store::query()->create(['store_name' => 'Other', 'code' => 'OTHER'.uniqid(), 'is_active' => true]);
        $foreign = PosModifier::query()->create(['store_id' => $otherStore->id, 'name' => 'Extra shot', 'price_delta' => 9000, 'is_active' => true]);
        $entry = $this->orderEntryWithModifier($context, $foreign->id, priceDelta: 3000);

        $this->sync($context, [$entry])
            ->assertJsonPath('data.results.0.status', 'ok')
            ->assertJsonPath('data.results.0.price_mismatch', false);

        $this->assertDatabaseHas('order_detail_modifiers', [
            'modifier_id' => null,
            'name' => 'Extra shot',
            'price_delta' => 3000,
            'subtotal' => 6000,
        ]);
    }

    public function test_modifier_price_change_is_flagged_as_mismatch(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $modifier = PosModifier::query()->create(['store_id' => $context['store']->id, 'name' => 'Extra shot', 'price_delta' => 5000, 'is_active' => true]);
        $entry = $this->orderEntryWithModifier($context, $modifier->id, priceDelta: 3000);

        $this->sync($context, [$entry])
            ->assertJsonPath('data.results.0.status', 'ok')
            ->assertJsonPath('data.results.0.price_mismatch', true);

        $this->assertDatabaseHas('order_detail_modifiers', ['modifier_id' => $modifier->id, 'price_delta' => 3000]);
    }

    public function test_rejected_entry_can_succeed_after_the_cause_is_fixed(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $otherStore = Store::query()->create(['store_name' => 'Other', 'code' => 'OTHER'.uniqid(), 'is_active' => true]);
        $otherCategory = Category::query()->create(['store_id' => $otherStore->id, 'category_name' => 'Other']);
        $misplaced = Product::query()->create([
            'store_id' => $otherStore->id,
            'product_name' => 'Americano',
            'sku' => 'SKU'.uniqid(),
            'category_id' => $otherCategory->id,
            'product_type' => 'menu',
            'unit_of_measure' => 'pcs',
            'selling_price' => 10000,
            'is_active' => true,
        ]);
        $entry = $this->orderEntry($context, productId: $misplaced->id);

        $this->sync($context, [$entry])->assertJsonPath('data.results.0.code', 'product_not_found');

        $misplaced->update(['store_id' => $context['store']->id]);

        $this->sync($context, [$entry])
            ->assertJsonPath('data.results.0.status', 'ok')
            ->assertJsonPath('data.results.0.duplicate', false);
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_unexpected_error_marks_the_rest_of_the_batch_for_retry(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        Exceptions::fake();
        $context['session']->update(['status' => 'closed', 'closed_at' => now()]);
        $this->app->bind(OrderHandler::class, fn () => new class implements SyncEntryHandler
        {
            public function handle(SyncContext $context, string $localId, array $payload): array
            {
                throw new RuntimeException('boom');
            }
        });
        $sessionLocalId = (string) Str::uuid();

        $this->sync($context, [
            $this->sessionOpenEntry($context, $sessionLocalId),
            $this->orderEntry($context, sessionLocalId: $sessionLocalId, sessionServerId: null),
            $this->orderEntry($context, sessionLocalId: $sessionLocalId, sessionServerId: null),
        ])
            ->assertOk()
            ->assertJsonPath('data.results.0.status', 'ok')
            ->assertJsonPath('data.results.1.status', 'retry')
            ->assertJsonPath('data.results.1.code', 'server_error')
            ->assertJsonPath('data.results.2.status', 'retry')
            ->assertJsonPath('data.results.2.code', 'server_error');

        $this->assertDatabaseHas('cashier_sessions', ['client_id' => $sessionLocalId]);
        $this->assertDatabaseCount('pos_sync_entries', 1);
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_custom_item_is_stored_without_product_and_without_stock(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $entry = $this->orderEntry($context);
        $entry['payload']['items'] = [[
            'type' => 'custom', 'product_id' => null, 'name' => 'Tambahan sambal',
            'unit_price' => 3000, 'quantity' => 1, 'notes' => null, 'modifiers' => [],
        ]];
        $entry['payload'] = array_merge($entry['payload'], ['subtotal' => 3000, 'total' => 3000, 'change' => 47000]);

        $this->sync($context, [$entry])->assertJsonPath('data.results.0.status', 'ok');

        $this->assertDatabaseHas('order_details', ['item_type' => 'custom', 'item_name' => 'Tambahan sambal', 'product_id' => null]);
        $this->assertDatabaseCount('stock_transactions', 0);
    }

    public function test_custom_item_with_modifier_is_rejected(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $entry = $this->orderEntry($context);
        $entry['payload']['items'][0] = [
            'type' => 'custom', 'product_id' => null, 'name' => 'Manual',
            'unit_price' => 10000, 'quantity' => 2, 'notes' => null,
            'modifiers' => [['modifier_id' => null, 'name' => 'Extra', 'price_delta' => 0, 'quantity' => 1]],
        ];

        $this->sync($context, [$entry])
            ->assertJsonPath('data.results.0.status', 'rejected')
            ->assertJsonPath('data.results.0.code', 'invalid_payload');
    }

    public function test_non_cash_order_records_total_as_amount_paid(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $entry = $this->orderEntry($context);
        $entry['payload'] = array_merge($entry['payload'], ['payment_method' => 'qris', 'amount_paid' => null, 'change' => null]);

        $this->sync($context, [$entry])->assertJsonPath('data.results.0.status', 'ok');

        $this->assertDatabaseHas('payments', ['payment_method' => 'qris', 'amount_paid' => 20000, 'change_amount' => 0, 'payment_status' => 'success']);
    }

    public function test_discount_above_subtotal_is_clamped(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $entry = $this->orderEntry($context);
        $entry['payload'] = array_merge($entry['payload'], ['discount' => 25000, 'total' => 0, 'amount_paid' => 0, 'change' => 0]);

        $this->sync($context, [$entry])->assertJsonPath('data.results.0.status', 'ok');

        $this->assertDatabaseHas('orders', ['subtotal' => 20000, 'discount' => 20000, 'total_amount' => 0]);
    }

    public function test_session_close_matches_server_summary(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $this->sync($context, [$this->orderEntry($context)])->assertOk();

        $this->sync($context, [$this->sessionCloseEntry($context, expectedCash: 520000, cashSales: 20000)])
            ->assertJsonPath('data.results.0.status', 'ok')
            ->assertJsonPath('data.results.0.server_id', $context['session']->id)
            ->assertJsonPath('data.results.0.summary_mismatch', false);

        $this->assertDatabaseHas('cashier_sessions', [
            'id' => $context['session']->id,
            'status' => 'closed',
            'expected_cash' => 520000,
            'cash_difference' => 0,
            'closed_at' => '2026-10-11 17:00:00',
            'closed_by' => $context['employee']->id,
            'summary_mismatch' => false,
        ]);
        $this->assertSame(520000, $context['session']->fresh()->client_summary['expected_cash']);
    }

    public function test_session_close_flags_a_summary_mismatch(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);

        $this->sync($context, [$this->sessionCloseEntry($context, expectedCash: 530000, cashSales: 30000)])
            ->assertJsonPath('data.results.0.status', 'ok')
            ->assertJsonPath('data.results.0.summary_mismatch', true);
        $this->assertDatabaseHas('cashier_sessions', ['id' => $context['session']->id, 'status' => 'closed', 'summary_mismatch' => true]);
    }

    public function test_session_close_counts_synced_cash_movements(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $close = $this->sessionCloseEntry($context, expectedCash: 500000, cashSales: 20000);
        $close['payload']['client_summary']['cash_out'] = 20000;

        $this->sync($context, [$this->orderEntry($context), $this->cashMovementEntry($context), $close])
            ->assertJsonPath('data.results.0.status', 'ok')
            ->assertJsonPath('data.results.1.status', 'ok')
            ->assertJsonPath('data.results.2.status', 'ok')
            ->assertJsonPath('data.results.2.summary_mismatch', false);

        $this->assertDatabaseHas('cashier_sessions', ['id' => $context['session']->id, 'expected_cash' => 500000, 'cash_difference' => 0]);
    }

    public function test_closing_an_already_closed_session_is_rejected(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $context['session']->update(['status' => 'closed', 'closed_at' => now()]);

        $this->sync($context, [$this->sessionCloseEntry($context, expectedCash: 500000, cashSales: 0)])
            ->assertJsonPath('data.results.0.status', 'rejected')
            ->assertJsonPath('data.results.0.code', 'session_closed');
    }

    public function test_cash_movement_into_closed_session_is_rejected(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $context['session']->update(['status' => 'closed', 'closed_at' => now()]);

        $this->sync($context, [$this->cashMovementEntry($context)])
            ->assertJsonPath('data.results.0.status', 'rejected')
            ->assertJsonPath('data.results.0.code', 'session_closed');
    }

    public function test_cash_movement_keeps_the_tablet_time(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $entry = $this->cashMovementEntry($context);

        $this->sync($context, [$entry])->assertJsonPath('data.results.0.status', 'ok');

        $this->assertDatabaseHas('cashier_cash_movements', [
            'client_id' => $entry['local_id'],
            'cashier_session_id' => $context['session']->id,
            'employee_id' => $context['employee']->id,
            'type' => 'cash_out',
            'amount' => 20000,
            'created_at' => '2026-10-11 09:00:00',
        ]);
    }

    public function test_orders_can_be_searched_by_client_order_number(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $this->sync($context, $this->twoOrdersWithDifferentNumbers($context))->assertOk();

        $this->getJson('/api/pos/orders?store_id='.$context['store']->id.'&search=T1-261011-0001')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.client_order_number', 'T1-261011-0001');
    }

    public function test_orders_can_be_searched_by_final_order_number(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $response = $this->sync($context, $this->twoOrdersWithDifferentNumbers($context))->assertOk();
        $orderNumber = $response->json('data.results.1.order_number');

        $this->getJson('/api/pos/orders/paginated?store_id='.$context['store']->id.'&search='.$orderNumber)
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.order_number', $orderNumber)
            ->assertJsonPath('data.data.0.client_order_number', 'T1-261011-0002');
    }

    public function test_resend_with_reordered_keys_is_a_duplicate(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $entry = $this->orderEntry($context);
        $this->sync($context, [$entry])->assertJsonPath('data.results.0.status', 'ok');

        $reordered = $entry;
        $reordered['payload'] = array_reverse($entry['payload'], true);
        $reordered['payload']['items'][0] = array_reverse($entry['payload']['items'][0], true);

        $this->sync($context, [$reordered])
            ->assertJsonPath('data.results.0.status', 'ok')
            ->assertJsonPath('data.results.0.duplicate', true);
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_resend_with_whole_numbers_encoded_as_floats_is_a_duplicate(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $entry = $this->orderEntry($context);
        $this->sync($context, [$entry])->assertJsonPath('data.results.0.status', 'ok');

        $asFloats = $entry;
        foreach (['subtotal', 'discount', 'total', 'amount_paid', 'change'] as $field) {
            $asFloats['payload'][$field] = (float) $entry['payload'][$field];
        }
        $asFloats['payload']['items'][0]['unit_price'] = 10000.0;

        $this->sync($context, [$asFloats])
            ->assertJsonPath('data.results.0.status', 'ok')
            ->assertJsonPath('data.results.0.duplicate', true);
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_timestamp_outside_column_range_is_rejected_instead_of_failing_every_resend(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $entry = $this->cashMovementEntry($context);
        $entry['payload']['created_at'] = '1970-01-01T00:00:00Z';

        $this->sync($context, [$entry])
            ->assertJsonPath('data.results.0.status', 'rejected')
            ->assertJsonPath('data.results.0.code', 'invalid_payload');
        $this->assertDatabaseCount('cashier_cash_movements', 0);
    }

    public function test_amount_beyond_column_range_is_rejected_instead_of_failing_every_resend(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $huge = 50000000000000;
        $entry = $this->orderEntry($context, unitPrice: $huge);
        $entry['payload'] = array_merge($entry['payload'], ['amount_paid' => $huge * 2, 'change' => 0]);

        $this->sync($context, [$entry])
            ->assertJsonPath('data.results.0.status', 'rejected')
            ->assertJsonPath('data.results.0.code', 'invalid_payload');
        $this->assertDatabaseCount('orders', 0);
    }

    private function twoOrdersWithDifferentNumbers(array $context): array
    {
        $second = $this->orderEntry($context);
        $second['payload']['client_order_number'] = 'T1-261011-0002';

        return [$this->orderEntry($context), $second];
    }

    private const MISSING = '__missing__';

    public function test_invalid_payload_messages_are_in_indonesian(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);

        $cases = [
            ['ordered_at', self::MISSING, 'ordered at wajib diisi.'],
            ['amount_paid', self::MISSING, 'amount paid wajib diisi.'],
            ['items.0.modifiers', self::MISSING, 'items.0.modifiers wajib dikirim.'],
            ['session_local_id', 'abc', 'session local id harus berupa UUID.'],
            ['employee_id', 'abc', 'employee id harus berupa bilangan bulat.'],
            ['subtotal', 'abc', 'subtotal harus berupa angka.'],
            ['client_order_number', 123, 'client order number harus berupa teks.'],
            ['items', 'abc', 'items harus berupa daftar.'],
            ['ordered_at', 'besok', 'ordered at harus berupa tanggal.'],
            ['ordered_at', '1970-01-01T00:00:00Z', 'ordered at harus pada atau setelah 2000-01-01.'],
            ['ordered_at', '2040-01-01T00:00:00Z', 'ordered at harus sebelum 2038-01-19.'],
            ['payment_method', 'gopay', 'payment method tidak dikenal.'],
            ['items.0.quantity', 0, 'items.0.quantity harus lebih dari 0.'],
            ['discount', -1, 'discount minimal 0.'],
            ['items.0.quantity', 20000, 'items.0.quantity maksimal 10000.'],
            ['client_order_number', str_repeat('A', 41), 'client order number maksimal 40 karakter.'],
        ];

        $entries = array_map(function (array $case) use ($context) {
            [$path, $value] = $case;
            $entry = $this->orderEntry($context);
            if ($value === self::MISSING) {
                Arr::forget($entry['payload'], $path);
            } else {
                data_set($entry['payload'], $path, $value);
            }

            return $entry;
        }, $cases);

        $results = $this->sync($context, $entries)->assertOk()->json('data.results');

        foreach ($cases as $i => [$path, , $message]) {
            $this->assertSame('rejected', $results[$i]['status'], "baris {$i} ({$path})");
            $this->assertSame('invalid_payload', $results[$i]['code'], "baris {$i} ({$path})");
            $this->assertSame('Data tidak valid: '.$message, $results[$i]['message'], "baris {$i} ({$path})");
        }
    }

    private function orderEntryWithModifier(array $context, int $modifierId, int $priceDelta): array
    {
        $entry = $this->orderEntry($context);
        $entry['payload']['items'][0]['modifiers'] = [
            ['modifier_id' => $modifierId, 'name' => 'Extra shot', 'price_delta' => $priceDelta, 'quantity' => 1],
        ];
        $total = 20000 + $priceDelta * 2;

        $entry['payload'] = array_merge($entry['payload'], ['subtotal' => $total, 'total' => $total, 'change' => 50000 - $total]);

        return $entry;
    }

    /**
     * Store B: the same employee has access (employee_store) and an open session there,
     * while the user's current_store_id stays store A.
     */
    private function secondStoreFor(array $context): array
    {
        $store = Store::query()->create(['store_name' => 'Cabang B', 'code' => 'CB'.uniqid(), 'is_active' => true]);
        DB::table('employee_store')->insert([
            'employee_id' => $context['employee']->id,
            'store_id' => $store->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $category = Category::query()->create(['store_id' => $store->id, 'category_name' => 'Premium Series'.uniqid()]);
        $product = Product::query()->create([
            'store_id' => $store->id,
            'product_name' => 'Americano',
            'sku' => 'SKU'.uniqid(),
            'category_id' => $category->id,
            'product_type' => 'menu',
            'unit_of_measure' => 'pcs',
            'current_stock' => 100,
            'selling_price' => 10000,
            'is_active' => true,
        ]);
        $session = CashierSession::query()->create([
            'store_id' => $store->id,
            'employee_id' => $context['employee']->id,
            'opened_by' => $context['employee']->id,
            'opening_cash' => 500000,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        return [...$context, 'store' => $store, 'category' => $category, 'product' => $product, 'session' => $session];
    }

    private function sync(array $context, array $entries)
    {
        return $this->postJson('/api/pos/sync', ['store_id' => $context['store']->id, 'entries' => $entries]);
    }

    private function orderEntry(
        array $context,
        int $unitPrice = 10000,
        ?int $productId = null,
        ?string $localId = null,
        ?string $sessionLocalId = null,
        ?int $sessionServerId = -1,
    ): array {
        $total = $unitPrice * 2;

        return [
            'local_id' => $localId ?? (string) Str::uuid(),
            'type' => 'order',
            'payload' => [
                'session_local_id' => $sessionLocalId ?? (string) Str::uuid(),
                'session_server_id' => $sessionServerId === -1 ? $context['session']->id : $sessionServerId,
                'store_id' => $context['store']->id,
                'employee_id' => $context['employee']->id,
                'client_order_number' => 'T1-261011-0001',
                'ordered_at' => '2026-10-11T01:10:00Z',
                'order_type' => 'takeaway',
                'table_label' => null,
                'customer_name' => null,
                'payment_method' => 'cash',
                'subtotal' => $total,
                'discount' => 0,
                'total' => $total,
                'amount_paid' => 50000,
                'change' => 50000 - $total,
                'items' => [[
                    'type' => 'menu',
                    'product_id' => $productId ?? $context['product']->id,
                    'name' => 'Americano',
                    'unit_price' => $unitPrice,
                    'quantity' => 2,
                    'notes' => null,
                    'modifiers' => [],
                ]],
            ],
        ];
    }

    private function sessionOpenEntry(array $context, string $localId): array
    {
        return [
            'local_id' => $localId,
            'type' => 'session_open',
            'payload' => [
                'store_id' => $context['store']->id,
                'employee_id' => $context['employee']->id,
                'opening_cash' => 500000,
                'opening_notes' => null,
                'opened_at' => '2026-10-11T01:00:00Z',
            ],
        ];
    }

    private function cashMovementEntry(array $context): array
    {
        return [
            'local_id' => (string) Str::uuid(),
            'type' => 'cash_movement',
            'payload' => [
                'session_local_id' => (string) Str::uuid(),
                'session_server_id' => $context['session']->id,
                'type' => 'cash_out',
                'amount' => 20000,
                'category' => 'Operasional',
                'description' => 'Beli kantong plastik',
                'created_at' => '2026-10-11T02:00:00Z',
            ],
        ];
    }

    private function sessionCloseEntry(array $context, int $expectedCash, int $cashSales): array
    {
        return [
            'local_id' => (string) Str::uuid(),
            'type' => 'session_close',
            'payload' => [
                'session_local_id' => (string) Str::uuid(),
                'session_server_id' => $context['session']->id,
                'closing_cash' => $expectedCash,
                'closing_notes' => null,
                'closed_at' => '2026-10-11T10:00:00Z',
                'client_summary' => [
                    'expected_cash' => $expectedCash,
                    'cash_sales' => $cashSales,
                    'non_cash_sales' => 0,
                    'cash_in' => 0,
                    'cash_out' => 0,
                    'order_count' => $cashSales > 0 ? 1 : 0,
                ],
            ],
        ];
    }
}
