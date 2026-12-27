<?php

namespace Tests\Feature;

use App\Models\PosCategoryModifier;
use App\Models\PosModifier;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesPosContext;
use Tests\TestCase;

class PosMenuVersionTest extends TestCase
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

    public function test_version_is_returned_for_the_store(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);

        $response = $this->getJson('/api/pos/menu/version?store_id='.$context['store']->id)
            ->assertOk()
            ->assertJsonPath('status', 'sukses')
            ->assertJsonPath('data.store_id', $context['store']->id);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $response->json('data.version'));
        $this->assertNotNull($response->json('data.changed_at'));
    }

    public function test_version_stays_the_same_when_nothing_changed(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $before = $this->menuVersion($context);

        $this->travel(1)->seconds();

        $this->assertSame($before, $this->menuVersion($context));
    }

    public function test_version_changes_when_a_menu_product_is_added(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $before = $this->menuVersion($context);

        $this->travel(1)->seconds();
        $this->createProduct($context['store']->id, $context['category']->id, 'menu');

        $this->assertNotSame($before, $this->menuVersion($context));
    }

    public function test_version_changes_when_a_menu_product_price_changes(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $before = $this->menuVersion($context);

        $this->travel(1)->seconds();
        $context['product']->update(['selling_price' => 25000]);

        $this->assertNotSame($before, $this->menuVersion($context));
    }

    public function test_version_changes_when_a_menu_product_is_deactivated(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $before = $this->menuVersion($context);

        $this->travel(1)->seconds();
        $context['product']->update(['is_active' => false]);

        $this->assertNotSame($before, $this->menuVersion($context));
    }

    public function test_version_changes_when_a_menu_product_is_deleted_and_restored(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $before = $this->menuVersion($context);

        $this->travel(1)->seconds();
        $context['product']->delete();
        $afterDelete = $this->menuVersion($context);

        $this->travel(1)->seconds();
        $context['product']->restore();
        $afterRestore = $this->menuVersion($context);

        $this->assertNotSame($before, $afterDelete);
        $this->assertNotSame($afterDelete, $afterRestore);
    }

    public function test_version_changes_when_a_menu_product_is_force_deleted(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $before = $this->menuVersion($context);

        $this->travel(1)->seconds();
        $context['product']->forceDelete();

        $this->assertNotSame($before, $this->menuVersion($context));
    }

    public function test_version_changes_when_a_category_is_renamed(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $before = $this->menuVersion($context);

        $this->travel(1)->seconds();
        $context['category']->update(['category_name' => 'Signature Series']);

        $this->assertNotSame($before, $this->menuVersion($context));
    }

    public function test_version_changes_when_a_modifier_is_created(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $before = $this->menuVersion($context);

        $this->travel(1)->seconds();
        $this->postJson('/api/pos/modifiers', [
            'store_id' => $context['store']->id,
            'name' => 'Extra Shot',
            'price_delta' => 5000,
        ])->assertCreated();

        $this->assertNotSame($before, $this->menuVersion($context));
    }

    public function test_version_changes_when_a_modifier_is_assigned_to_a_category(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $modifier = $this->createModifier($context['store']->id);
        $before = $this->menuVersion($context);

        $this->travel(1)->seconds();
        $this->postJson('/api/pos/categories/'.$context['category']->id.'/modifiers', [
            'modifier_id' => $modifier->id,
        ])->assertOk();

        $this->assertNotSame($before, $this->menuVersion($context));
    }

    public function test_version_changes_when_a_modifier_price_changes(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $modifier = $this->createModifier($context['store']->id);
        $before = $this->menuVersion($context);

        $this->travel(1)->seconds();
        $this->patchJson('/api/pos/modifiers/'.$modifier->id, ['price_delta' => 7000])->assertOk();

        $this->assertNotSame($before, $this->menuVersion($context));
    }

    public function test_version_changes_when_a_modifier_is_deleted(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $modifier = $this->createModifier($context['store']->id);
        PosCategoryModifier::query()->create([
            'store_id' => $context['store']->id,
            'category_id' => $context['category']->id,
            'modifier_id' => $modifier->id,
            'is_active' => true,
        ]);
        $before = $this->menuVersion($context);

        $this->travel(1)->seconds();
        $this->deleteJson('/api/pos/modifiers/'.$modifier->id)->assertOk();

        $this->assertSame(0, PosCategoryModifier::query()->where('modifier_id', $modifier->id)->count());
        $this->assertNotSame($before, $this->menuVersion($context));
    }

    public function test_version_ignores_stock_movements(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $before = $this->menuVersion($context);

        $this->travel(1)->seconds();
        // Mimics the MySQL stock trigger: current_stock moves, updated_at does not.
        DB::table('products')->where('id', $context['product']->id)->update(['current_stock' => 90]);

        $this->assertSame($before, $this->menuVersion($context));
    }

    public function test_version_ignores_ingredient_products(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $before = $this->menuVersion($context);

        $this->travel(1)->seconds();
        $this->createProduct($context['store']->id, $context['category']->id, 'ingredient');

        $this->assertSame($before, $this->menuVersion($context));
    }

    public function test_version_ignores_other_stores(): void
    {
        $context = $this->posContext();
        $other = $this->posContext();
        Sanctum::actingAs($context['user']);
        $before = $this->menuVersion($context);

        $this->travel(1)->seconds();
        $other['product']->update(['selling_price' => 99000]);
        $this->createProduct($other['store']->id, $other['category']->id, 'menu');

        $this->assertSame($before, $this->menuVersion($context));
    }

    public function test_store_the_user_cannot_access_is_refused(): void
    {
        $context = $this->posContext();
        $other = $this->posContext();
        Sanctum::actingAs($context['user']);

        $this->getJson('/api/pos/menu/version?store_id='.$other['store']->id)
            ->assertForbidden()
            ->assertJsonPath('status', 'gagal');
    }

    public function test_guest_is_refused(): void
    {
        $context = $this->posContext();

        $this->getJson('/api/pos/menu/version?store_id='.$context['store']->id)
            ->assertUnauthorized()
            ->assertJsonPath('status', 'gagal');
    }

    private function menuVersion(array $context, ?int $storeId = null): string
    {
        return $this->getJson('/api/pos/menu/version?store_id='.($storeId ?? $context['store']->id))
            ->assertOk()
            ->json('data.version');
    }

    private function createProduct(int $storeId, int $categoryId, string $type): Product
    {
        return Product::query()->create([
            'store_id' => $storeId,
            'product_name' => $type === 'menu' ? 'Latte' : 'Susu UHT',
            'sku' => 'SKU'.uniqid(),
            'category_id' => $categoryId,
            'product_type' => $type,
            'unit_of_measure' => 'pcs',
            'current_stock' => 50,
            'selling_price' => 18000,
            'is_active' => true,
        ]);
    }

    private function createModifier(int $storeId): PosModifier
    {
        return PosModifier::query()->create([
            'store_id' => $storeId,
            'name' => 'Upsize'.uniqid(),
            'price_delta' => 3000,
            'is_active' => true,
        ]);
    }
}
