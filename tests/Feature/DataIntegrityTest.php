<?php

namespace Tests\Feature;

use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseRequest;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * D1.2 — حذف دور أو زبونة لها تاريخ مالي مرفوض، والمبالغ الكبيرة بالليرة تُخزَّن كاملة.
 */
class DataIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function customer(): User
    {
        return User::create([
            'name' => 'زبونة',
            'email' => 'c' . uniqid() . '@wasla.test',
            'password' => Hash::make('x'),
            'role_id' => Role::where('name', 'customer')->value('id'),
        ]);
    }

    public function test_deleting_a_role_that_has_users_is_blocked(): void
    {
        $this->customer();

        $this->expectException(QueryException::class);
        Role::where('name', 'customer')->delete();
    }

    public function test_deleting_a_customer_with_a_purchase_request_is_blocked(): void
    {
        $customer = $this->customer();
        PurchaseRequest::create(['customer_id' => $customer->id, 'status' => 'pending']);

        try {
            $customer->delete();
            $this->fail('حذف الزبونة كان يجب أن يُرفض.');
        } catch (QueryException) {
            $this->assertDatabaseHas('users', ['id' => $customer->id]);
            $this->assertDatabaseCount('purchase_requests', 1);
        }
    }

    public function test_customer_without_history_can_still_be_deleted(): void
    {
        $customer = $this->customer();
        $customer->delete();

        $this->assertDatabaseMissing('users', ['id' => $customer->id]);
    }

    private function admin(): User
    {
        return User::create([
            'name' => 'مديرة',
            'email' => 'a' . uniqid() . '@wasla.test',
            'password' => Hash::make('x'),
            'role_id' => Role::where('name', 'admin')->value('id'),
            'is_active' => true,
        ]);
    }

    private function storeWithProduct(): array
    {
        $owner = $this->customer();
        $store = Vendor::create(['owner_id' => $owner->id, 'store_name' => 'عبي خليجية', 'slug' => 'abaya-' . uniqid()]);
        $product = Product::create(['vendor_id' => $store->id, 'name' => 'عباية سوداء', 'slug' => 'abaya-black-' . uniqid(), 'price' => 450000, 'image' => 'products/abaya.webp']);

        return [$store, $product];
    }

    public function test_admin_delete_product_hides_it_but_keeps_the_row(): void
    {
        [, $product] = $this->storeWithProduct();

        $this->actingAs($this->admin())
            ->delete(route('admin.products.destroy', $product))
            ->assertRedirect(route('admin.products.index'));

        $this->assertNull(Product::find($product->id));
        $this->assertSoftDeleted('products', ['id' => $product->id]);
    }

    public function test_admin_delete_store_with_products_works_and_keeps_history(): void
    {
        [$store, $product] = $this->storeWithProduct();

        $this->actingAs($this->admin())
            ->delete(route('admin.vendors.destroy', $store))
            ->assertRedirect(route('admin.vendors.index'));

        $this->assertSoftDeleted('stores', ['id' => $store->id]);
        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_old_order_item_still_sees_a_hidden_product(): void
    {
        [, $product] = $this->storeWithProduct();
        $product->delete();

        $item = new OrderItem(['product_id' => $product->id]);

        $this->assertSame('عباية سوداء', $item->product?->name);
    }

    public function test_order_item_snapshot_keeps_image_and_size(): void
    {
        [, $product] = $this->storeWithProduct();
        $variant = ProductVariant::create(['product_id' => $product->id, 'option_name' => 'المقاس', 'option_value' => 'L', 'price' => 450000, 'sku' => 'AB-BLK-L']);

        $snap = OrderItem::localSnapshot($product, $variant);

        $this->assertSame('products/abaya.webp', $snap['image']);
        $this->assertSame('المقاس: L', $snap['variant']);
        $this->assertSame('AB-BLK-L', $snap['sku']);
    }

    public function test_large_syp_amount_is_stored_exactly(): void
    {
        $customer = $this->customer();
        $request = PurchaseRequest::create([
            'customer_id' => $customer->id,
            'status' => 'pending',
            'final_price' => 150000000.50, // 150 مليون ليرة — كانت تفيض في decimal(10,2)
        ]);

        $this->assertSame('150000000.50', (string) DB::table('purchase_requests')->where('id', $request->id)->value('final_price'));
    }
}
