<?php

namespace App\Services\Pos\Sync;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\OrderDetailModifier;
use App\Models\Payment;
use App\Models\PosModifier;
use App\Models\Product;
use App\Services\Pos\OrderNumberGenerator;
use App\Services\Pos\StockDeductionService;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class OrderHandler implements SyncEntryHandler
{
    use ValidatesSyncPayload;

    public function __construct(
        private readonly OrderNumberGenerator $orderNumbers,
        private readonly StockDeductionService $stockDeduction,
    ) {}

    public function handle(SyncContext $context, string $localId, array $payload): array
    {
        $data = $this->validatePayload($payload, [
            'session_local_id' => ['required', 'uuid'],
            'session_server_id' => ['nullable', 'integer'],
            'store_id' => ['required', 'integer'],
            'employee_id' => ['required', 'integer'],
            'client_order_number' => ['required', 'string', 'max:40'],
            'ordered_at' => ['required', 'date', ...self::DATE_WINDOW],
            'order_type' => ['required', Rule::in(['takeaway', 'dine_in_cashier'])],
            'table_label' => ['nullable', 'string', 'max:100'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['required', Rule::in(['cash', 'qris', 'transfer'])],
            'subtotal' => ['required', 'numeric', 'min:0', 'max:'.self::MAX_AMOUNT],
            'discount' => ['required', 'numeric', 'min:0', 'max:'.self::MAX_AMOUNT],
            'total' => ['required', 'numeric', 'min:0', 'max:'.self::MAX_AMOUNT],
            'amount_paid' => ['nullable', 'required_if:payment_method,cash', 'numeric', 'min:0', 'max:'.self::MAX_AMOUNT],
            'change' => ['nullable', 'required_if:payment_method,cash', 'numeric', 'min:0', 'max:'.self::MAX_AMOUNT],
            'items' => ['required', 'array', 'min:1'],
            'items.*.type' => ['required', Rule::in(['menu', 'custom'])],
            'items.*.product_id' => ['nullable', 'required_if:items.*.type,menu', 'integer'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:'.self::MAX_AMOUNT],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:'.self::MAX_QUANTITY],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
            'items.*.modifiers' => ['present', 'array'],
            'items.*.modifiers.*.modifier_id' => ['nullable', 'integer'],
            'items.*.modifiers.*.name' => ['required', 'string', 'max:255'],
            'items.*.modifiers.*.price_delta' => ['required', 'numeric', 'min:-'.self::MAX_AMOUNT, 'max:'.self::MAX_AMOUNT],
            'items.*.modifiers.*.quantity' => ['required', 'numeric', 'gt:0', 'max:'.self::MAX_QUANTITY],
        ]);

        $context->assertStore((int) $data['store_id']);
        $context->assertEmployeeInStore((int) $data['employee_id']);
        $session = $context->session($data, mustBeOpen: true);

        $lineTotals = $this->assertTotals($data);
        $products = $this->loadProducts($context, $data['items']);
        $modifiers = $this->loadModifiers($context, $data['items']);
        $orderedAt = $context->localTime($data['ordered_at']);
        $isCash = $data['payment_method'] === 'cash';

        $order = Order::query()->create([
            'client_id' => $localId,
            'client_order_number' => $data['client_order_number'],
            'store_id' => $context->storeId,
            'order_number' => $this->orderNumbers->generate(),
            'table_id' => null,
            'table_label' => $data['table_label'] ?? null,
            'order_type' => $data['order_type'],
            'customer_name' => $data['customer_name'] ?? null,
            'employee_id' => $data['employee_id'],
            'cashier_session_id' => $session->id,
            'order_date' => $orderedAt,
            'subtotal' => $data['subtotal'],
            'tax' => 0,
            // Same rule as OrderTotalService: the stored discount never exceeds the subtotal,
            // so subtotal - discount = total holds for revenue reports.
            'discount' => min((float) $data['discount'], (float) $data['subtotal']),
            'payment_fee' => 0,
            'total_amount' => $data['total'],
            'payment_method' => $data['payment_method'],
            'payment_status' => 'paid',
            'order_status' => 'preparing',
            'price_mismatch' => $this->hasPriceMismatch($data['items'], $products, $modifiers),
        ]);

        foreach ($data['items'] as $index => $item) {
            $detail = OrderDetail::query()->create([
                'order_id' => $order->id,
                'item_type' => $item['type'],
                'product_id' => $item['type'] === 'menu' ? $item['product_id'] : null,
                'item_name' => $item['name'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'subtotal' => $lineTotals[$index],
                'notes' => $item['notes'] ?? null,
            ]);

            foreach ($item['modifiers'] as $modifier) {
                $modifierId = $modifier['modifier_id'] ?? null;

                OrderDetailModifier::query()->create([
                    'order_detail_id' => $detail->id,
                    // The modifier may be from another store or deleted since the sale; keep only the snapshot.
                    'modifier_id' => $modifierId !== null && $modifiers->has($modifierId) ? $modifierId : null,
                    'name' => $modifier['name'],
                    'price_delta' => $modifier['price_delta'],
                    'quantity' => $modifier['quantity'],
                    'subtotal' => (float) $modifier['price_delta'] * (float) $modifier['quantity'] * (float) $item['quantity'],
                ]);
            }
        }

        Payment::query()->create([
            'order_id' => $order->id,
            'payment_method' => $data['payment_method'],
            'amount_paid' => $isCash ? $data['amount_paid'] : $data['total'],
            'change_amount' => $isCash ? (float) $data['amount_paid'] - (float) $data['total'] : 0,
            'payment_fee' => 0,
            'payment_date' => $orderedAt,
            'payment_status' => 'success',
        ]);

        // No StockAvailabilityService here: the sale already happened, stock may go negative.
        $this->stockDeduction->deduct($order, $orderedAt);

        return [
            'server_id' => $order->id,
            'order_number' => $order->order_number,
            'price_mismatch' => (bool) $order->price_mismatch,
        ];
    }

    /** @return array<int, float> line subtotal per item index */
    private function assertTotals(array $data): array
    {
        $lineTotals = [];
        $subtotal = 0.0;

        foreach ($data['items'] as $index => $item) {
            if ($item['type'] === 'custom' && $item['modifiers'] !== []) {
                throw new SyncRejected('invalid_payload', 'Data tidak valid: item manual tidak boleh memiliki modifier.');
            }

            $modifierTotal = 0.0;
            foreach ($item['modifiers'] as $modifier) {
                $modifierTotal += (float) $modifier['price_delta'] * (float) $modifier['quantity'] * (float) $item['quantity'];
            }

            $line = (float) $item['unit_price'] * (float) $item['quantity'] + $modifierTotal;
            $lineTotals[$index] = round($line, 2);
            $subtotal += $line;
        }

        $expectedTotal = max($subtotal - (float) $data['discount'], 0);
        $consistent = abs($subtotal - (float) $data['subtotal']) < 1
            && abs($expectedTotal - (float) $data['total']) < 1;

        if ($data['payment_method'] === 'cash') {
            $paid = (float) $data['amount_paid'];
            $consistent = $consistent
                && $paid + 1 > (float) $data['total']
                && abs(($paid - (float) $data['total']) - (float) $data['change']) < 1;
        }

        if (! $consistent) {
            throw new SyncRejected('invalid_totals', 'Total transaksi tidak konsisten dengan item, diskon, dan pembayaran.');
        }

        return $lineTotals;
    }

    private function loadProducts(SyncContext $context, array $items): Collection
    {
        $ids = collect($items)->where('type', 'menu')->pluck('product_id')->unique()->values();

        // Soft-deleted products still count: they existed when the sale happened.
        $products = Product::withTrashed()
            ->whereIn('id', $ids)
            ->where('store_id', $context->storeId)
            ->get()
            ->keyBy('id');

        $missing = $ids->diff($products->keys());
        if ($missing->isNotEmpty()) {
            throw new SyncRejected('product_not_found', 'Produk tidak ditemukan di toko ini: '.$missing->implode(', ').'.');
        }

        return $products;
    }

    /** @return Collection<int, string> price_delta keyed by modifier id, only this store's modifiers */
    private function loadModifiers(SyncContext $context, array $items): Collection
    {
        $ids = collect($items)
            ->flatMap(fn (array $item) => array_column($item['modifiers'], 'modifier_id'))
            ->filter()
            ->unique();

        return PosModifier::query()
            ->whereIn('id', $ids)
            ->where('store_id', $context->storeId)
            ->pluck('price_delta', 'id');
    }

    private function hasPriceMismatch(array $items, Collection $products, Collection $modifiers): bool
    {
        foreach ($items as $item) {
            if ($item['type'] === 'menu'
                && abs((float) $products[$item['product_id']]->selling_price - (float) $item['unit_price']) >= 1) {
                return true;
            }

            foreach ($item['modifiers'] as $modifier) {
                $id = $modifier['modifier_id'] ?? null;
                if ($id !== null && $modifiers->has($id)
                    && abs((float) $modifiers[$id] - (float) $modifier['price_delta']) >= 1) {
                    return true;
                }
            }
        }

        return false;
    }
}
