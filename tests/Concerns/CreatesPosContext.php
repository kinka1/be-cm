<?php

namespace Tests\Concerns;

use App\Models\CashierSession;
use App\Models\Category;
use App\Models\Employee;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;

trait CreatesPosContext
{
    /**
     * A store with one operator (user + employee with store access), one category,
     * one menu product priced 10000 and an open cashier session with 500000 opening cash.
     *
     * @return array{store: Store, role: Role, employee: Employee, user: User, category: Category, product: Product, session: CashierSession}
     */
    protected function posContext(): array
    {
        $store = Store::query()->create(['store_name' => 'Calon Mantu', 'code' => 'CM'.uniqid(), 'is_active' => true]);
        $role = Role::query()->create(['role_name' => 'operator'.uniqid(), 'permissions' => json_encode([])]);
        $employee = Employee::query()->create([
            'store_id' => $store->id,
            'full_name' => 'Operator A',
            'email' => 'operator'.uniqid().'@example.com',
            'join_date' => now()->toDateString(),
            'role_id' => $role->id,
            'status' => 'active',
        ]);
        $user = User::factory()->create([
            'employee_id' => $employee->id,
            'current_store_id' => $store->id,
            'username' => 'operator'.uniqid(),
        ]);
        DB::table('employee_store')->insert([
            'employee_id' => $employee->id,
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
            'employee_id' => $employee->id,
            'opened_by' => $employee->id,
            'opening_cash' => 500000,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        return compact('store', 'role', 'employee', 'user', 'category', 'product', 'session');
    }
}
