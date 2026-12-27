<?php

namespace App\Http\Controllers\Api\Pos;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        // This list is unpaginated: a busy store's whole history (16k+ orders) exhausted PHP
        // memory and returned 500. Full history belongs to `orders/paginated`.
        if (! $request->filled('date') && ! $request->filled('search')) {
            $request->merge(['date' => now()->toDateString()]);
        }

        return response()->json([
            'status' => 'sukses',
            'message' => 'ok',
            'data' => $this->orderQuery($request)->get(),
        ]);
    }

    public function paginated(Request $request): JsonResponse
    {
        $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json([
            'status' => 'sukses',
            'message' => 'ok',
            'data' => $this->orderQuery($request)->paginate($request->integer('per_page', 15)),
        ]);
    }

    public function show(Order $order): JsonResponse
    {
        return response()->json([
            'status' => 'sukses',
            'message' => 'ok',
            'data' => $order->load(['store', 'details.product', 'details.modifiers', 'payment']),
        ]);
    }

    private function orderQuery(Request $request): Builder
    {
        $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $query = Order::query()->with(['store', 'details.product', 'details.modifiers', 'payment'])->orderByDesc('order_date');

        if ($request->filled('store_id')) {
            $query->where('store_id', $request->integer('store_id'));
        }

        if ($request->filled('order_status')) {
            $query->where('order_status', $request->string('order_status'));
        }

        if ($request->filled('payment_status')) {
            $query->where('payment_status', $request->string('payment_status'));
        }

        if ($request->filled('date')) {
            $query->whereDate('order_date', $request->string('date'));
        }

        // Receipts may show either the server number or the tablet's temporary number.
        if ($request->filled('search')) {
            $search = trim((string) $request->string('search'));
            $query->where(fn (Builder $builder) => $builder
                ->where('order_number', 'like', "%{$search}%")
                ->orWhere('client_order_number', 'like', "%{$search}%"));
        }

        return $query;
    }
}
