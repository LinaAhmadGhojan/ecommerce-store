<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** متجر وصلة باللوحة الجديدة: منتجات، ألوان ومقاسات وصور، مخزون، تصنيفات وماركات. */
class AdminCatalogTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('public');
        ExchangeRate::create(['from_currency' => 'AED', 'to_currency' => 'SYP', 'rate' => 38, 'product_fee_aed' => 75, 'accessory_fee_aed' => 50, 'is_current' => true]);
        $owner = $this->user('seller');
        $this->vendor = Vendor::create(['owner_id' => $owner->id, 'store_name' => 'متجر وصلة', 'slug' => 'wasla-store', 'status' => 'active']);
    }

    private function user(string $role): User
    {
        return User::create(['name' => $role, 'email' => uniqid().'@wasla.test', 'password' => Hash::make('x'), 'role_id' => Role::where('name', $role)->value('id'), 'is_active' => true]);
    }

    private function as(string $role): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->user($role)->createToken('admin-panel', ['panel'])->plainTextToken);
    }

    public function test_create_product_add_color_with_sizes_and_images_then_stock(): void
    {
        $api = $this->as('staff');   // الموظفة عندها صلاحية المتجر

        $id = $api->postJson('/api/v1/admin/catalog/products', ['name' => 'فستان صيفي', 'vendor_id' => $this->vendor->id, 'price' => 20])
            ->assertCreated()->json('id');
        $this->assertFalse(Product::find($id)->is_active);   // جديد = مخفي

        $res = $api->post("/api/v1/admin/catalog/products/{$id}/colors", [
            'name' => 'أزرق', 'hex' => '#3366cc',
            'sizes' => [
                ['size_name' => 'S', 'price' => '20', 'stock_qty' => 5],
                ['size_name' => 'M', 'price' => '21.5', 'stock_qty' => 0],
            ],
            'images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ], ['Accept' => 'application/json'])->assertOk();

        $res->assertJsonPath('colors.0.name', 'أزرق')->assertJsonCount(2, 'colors.0.sizes')->assertJsonCount(2, 'colors.0.images');
        $this->assertSame(2, ProductVariant::where('product_id', $id)->count());

        $api->patchJson("/api/v1/admin/catalog/products/{$id}", ['is_active' => true, 'sale_price' => 25])->assertStatus(422);   // تخفيض أكبر من السعر
        $api->patchJson("/api/v1/admin/catalog/products/{$id}", ['is_active' => true, 'sale_price' => 15])->assertOk()->assertJsonPath('product.is_active', true);

        $variant = ProductVariant::where('product_id', $id)->where('stock_qty', 0)->first();
        $api->patchJson("/api/v1/admin/catalog/variants/{$variant->id}/stock", ['stock_qty' => 7])->assertOk();

        $list = $api->getJson('/api/v1/admin/catalog/products?q=فستان')->assertOk();
        $list->assertJsonPath('data.0.stock_total', 12)->assertJsonPath('data.0.out_of_stock', 0);

        $key = $res->json('colors.0.key');
        $api->deleteJson("/api/v1/admin/catalog/products/{$id}/colors/{$key}")->assertOk()->assertJsonCount(0, 'colors');
    }

    public function test_stock_filters_and_stats(): void
    {
        $p = Product::create(['name' => 'بلوزة', 'slug' => 'b', 'vendor_id' => $this->vendor->id, 'price' => 10, 'is_active' => true]);
        $p->variants()->create(['option_name' => 'م', 'option_value' => 'S', 'price' => 10, 'stock_qty' => 0]);
        $q = Product::create(['name' => 'تنورة', 'slug' => 't', 'vendor_id' => $this->vendor->id, 'price' => 10, 'is_active' => true]);
        $q->variants()->create(['option_name' => 'م', 'option_value' => 'S', 'price' => 10, 'stock_qty' => 2]);

        $api = $this->as('admin');
        $api->getJson('/api/v1/admin/catalog/products?stock=out')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'بلوزة');
        $api->getJson('/api/v1/admin/catalog/products?stock=low')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'تنورة');
        $api->getJson('/api/v1/admin/catalog/products')->assertJsonPath('stats.out_of_stock', 1)->assertJsonPath('stats.low_stock', 1);
    }

    public function test_categories_brands_and_delete_rules(): void
    {
        $api = $this->as('admin');
        $parent = $api->postJson('/api/v1/admin/catalog/categories', ['name' => 'نسائي'])->assertCreated()->json('id');
        $child = $api->postJson('/api/v1/admin/catalog/categories', ['name' => 'فساتين', 'parent_id' => $parent])->assertCreated()->json('id');
        $api->patchJson("/api/v1/admin/catalog/categories/{$child}", ['name' => 'فساتين', 'parent_id' => $child])->assertStatus(422);
        $api->postJson('/api/v1/admin/catalog/brands', ['name' => 'Wasla'])->assertCreated();

        $opts = $api->getJson('/api/v1/admin/catalog/options')->assertOk();
        $this->assertContains('نسائي › فساتين', collect($opts->json('categories'))->pluck('name')->all());
        $this->assertSame(1, Brand::count());
        $this->assertSame(2, Category::count());

        $p = Product::create(['name' => 'x', 'slug' => 'x', 'vendor_id' => $this->vendor->id, 'price' => 1]);
        $api->deleteJson("/api/v1/admin/catalog/products/{$p->id}")->assertOk()->assertJsonPath('deleted', true);
    }

    public function test_accountant_cannot_manage_catalog(): void
    {
        $this->as('accountant')->getJson('/api/v1/admin/catalog/products')->assertForbidden();
    }
}
