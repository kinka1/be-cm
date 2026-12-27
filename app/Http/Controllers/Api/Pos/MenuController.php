<?php

namespace App\Http\Controllers\Api\Pos;

use App\Http\Controllers\Controller;
use App\Models\CalonMantu;
use App\Models\Category;
use App\Models\PosCategoryModifier;
use App\Models\PosModifier;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class MenuController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $menu = $this->menuQuery($request)->paginate($this->perPage($request));

        return response()->json([
            'status' => 'sukses',
            'message' => 'ok',
            'data' => $menu->through(fn (Product $product): array => $this->menuItem($product)),
        ]);
    }

    /**
     * A cheap fingerprint of the store's POS menu, so tablets can tell when to re-download it.
     * Stock is left out on purpose: the MySQL trigger moves current_stock without touching updated_at.
     */
    public function version(Request $request): JsonResponse
    {
        $data = $request->validate([
            'store_id' => ['required', 'integer', 'exists:stores,id'],
        ], [
            'store_id.required' => 'Store wajib diisi.',
            'store_id.integer' => 'Store tidak valid.',
            'store_id.exists' => 'Store tidak ditemukan.',
        ]);
        $storeId = (int) $data['store_id'];

        $stamps = [
            'products' => $this->stamp(
                Product::withTrashed()->where('store_id', $storeId)->where('product_type', 'menu')
            ),
            'categories' => $this->stamp(Category::query()->where('store_id', $storeId)),
            'modifiers' => $this->stamp(PosModifier::query()->where('store_id', $storeId)),
            'category_modifiers' => $this->stamp(PosCategoryModifier::query()->where('store_id', $storeId)),
        ];

        $changedAt = collect($stamps)->pluck('changed_at')->filter()->max();

        return response()->json([
            'status' => 'sukses',
            'message' => 'ok',
            'data' => [
                'store_id' => $storeId,
                'version' => sha1(json_encode($stamps)),
                'changed_at' => $changedAt ? Carbon::parse($changedAt)->toJSON() : null,
            ],
        ]);
    }

    public function tableMenu(Request $request, string $qrCode): JsonResponse
    {
        $table = CalonMantu::query()->where('qr_code', $qrCode)->firstOrFail();

        $menu = $this->menuQuery($request, $table->store_id)->paginate($this->perPage($request));

        return response()->json([
            'status' => 'sukses',
            'message' => 'ok',
            'data' => [
                'table' => $table,
                'menu' => $menu->through(fn (Product $product): array => $this->menuItem($product)),
            ],
        ]);
    }

    private function menuQuery(Request $request, ?int $storeId = null): Builder
    {
        $query = Product::query()
            ->with(['category.categoryModifiers.modifier'])
            ->where('is_active', true)
            ->where('product_type', 'menu')
            ->orderBy('product_name');

        if ($storeId !== null) {
            $query->where('store_id', $storeId);
        } elseif ($request->filled('store_id')) {
            $query->where('store_id', $request->integer('store_id'));
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->integer('category_id'));
        }

        if ($request->filled('search')) {
            $search = $request->string('search');

            $query->where(function (Builder $builder) use ($search) {
                $builder->where('product_name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    private function menuItem(Product $product): array
    {
        $data = $product->toArray();
        $categoryModifiers = $product->category?->categoryModifiers ?? collect();

        $data['modifiers'] = $categoryModifiers
            ->filter(fn ($categoryModifier): bool => (bool) $categoryModifier->is_active && (bool) $categoryModifier->modifier?->is_active)
            ->map(fn ($categoryModifier): array => [
                'id' => $categoryModifier->modifier->id,
                'name' => $categoryModifier->modifier->name,
                'price_delta' => $categoryModifier->modifier->price_delta,
                'is_active' => (bool) $categoryModifier->modifier->is_active,
            ])
            ->values()
            ->all();

        unset($data['category']);

        return $data;
    }

    /**
     * How many rows the query holds and when the newest of them changed.
     * Edits, soft deletes and restores move MAX(updated_at); hard deletes (incl. FK cascades) move COUNT(*).
     *
     * @return array{count: int, changed_at: ?string}
     */
    private function stamp(Builder $query): array
    {
        $row = $query->toBase()
            ->selectRaw('COUNT(*) AS row_count, MAX(updated_at) AS changed_at')
            ->first();

        return ['count' => (int) $row->row_count, 'changed_at' => $row->changed_at];
    }

    private function perPage(Request $request): int
    {
        return min(max($request->integer('per_page', 15), 1), 100);
    }
}
