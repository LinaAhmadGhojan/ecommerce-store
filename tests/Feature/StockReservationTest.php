<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Delivery\OrderDeliveryService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * WP-05.3 — المخزون: بينخصم وقت الطلب، ما بينباع شي خالص، وبيرجع إذا انلغى أو رجع الطلب (مرة وحدة).
 */
class StockReservationTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private Address $address;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->customer = $this->user('customer');
        $vendor = Vendor::create(['owner_id' => $this->user('seller')->id, 'store_name' => 'متجر', 'slug' => 'shop-'.uniqid()]);
        $this->product = Product::create(['vendor_id' => $vendor->id, 'name' => 'فستان', 'slug' => 'dress-'.uniqid(), 'price' => 20, 'is_active' => true]);
        $this->address = Address::create([
            'user_id' => $this->customer->id, 'recipient_name' => 'ريم', 'phone' => '0933', 'country' => 'SY',
            'city' => 'دمشق', 'postal_code' => '0000', 'street_address' => 'المزة', 'latitude' => 33.5, 'longitude' => 36.2,
        ]);
    }

    private function user(string $role): User
    {
        return User::create([
            'name' => $role, 'email' => uniqid($role).'@wasla.test', 'phone' => (string) random_int(100000000, 999999999),
            'password' => Hash::make('secret-pass'), 'role_id' => Role::where('name', $role)->value('id'), 'is_active' => true,
        ]);
    }

    private function variant(int $stock, string $value = 'M'): ProductVariant
    {
        return ProductVariant::create(['product_id' => $this->product->id, 'option_name' => 'size', 'option_value' => $value, 'price' => 20, 'stock_qty' => $stock]);
    }

    private function cart(?ProductVariant $variant, int $qty, ?User $who = null): void
    {
        CartItem::create(['user_id' => ($who ?? $this->customer)->id, 'product_id' => $this->product->id, 'product_variant_id' => $variant?->id, 'quantity' => $qty]);
    }

    private function placeOrder(?User $who = null)
    {
        $who ??= $this->customer;
        $address = $who->is($this->customer) ? $this->address : Address::create($this->address->only(['recipient_name', 'phone', 'country', 'city', 'postal_code', 'street_address', 'latitude', 'longitude']) + ['user_id' => $who->id]);

        return $this->actingAs($who)->postJson('/api/orders', [
            'shipping_address_id' => $address->id,
            'payment_method' => 'sham_cash',
            'transfer_code' => 'TX-'.uniqid(),
        ]);
    }

    public function test_order_takes_quantity_out_of_stock(): void
    {
        $v = $this->variant(5);
        $this->cart($v, 2);

        $this->placeOrder()->assertSuccessful();

        $this->assertSame(3, $v->fresh()->stock_qty);
        $this->assertTrue((bool) Order::latest('id')->first()->items()->first()->stock_reserved);
    }

    public function test_cannot_order_more_than_available_and_nothing_changes(): void
    {
        $small = $this->variant(1, 'S');
        $big = $this->variant(10, 'L');
        $this->cart($small, 2);
        $this->cart($big, 1);

        $this->placeOrder()->assertStatus(422)->assertJsonPath('errors.stock.0', '«فستان (S)»: متوفر 1 بس، وبالسلة 2.');

        $this->assertSame(1, $small->fresh()->stock_qty);
        $this->assertSame(10, $big->fresh()->stock_qty);   // ولا قطعة انخصمت
        $this->assertSame(0, Order::count());
    }

    public function test_all_short_items_are_listed_in_one_arabic_message(): void
    {
        $this->cart($this->variant(0, 'S'), 1);
        $this->cart($this->variant(1, 'L'), 3);

        $this->placeOrder()->assertStatus(422)
            ->assertJsonPath('message', '«فستان (S)» خلص من المخزون. «فستان (L)»: متوفر 1 بس، وبالسلة 3.');
    }

    public function test_sold_out_item_is_refused(): void
    {
        $v = $this->variant(0);
        $this->cart($v, 1);

        $this->placeOrder()->assertStatus(422)->assertJsonPath('errors.stock.0', '«فستان (M)» خلص من المخزون.');
    }

    public function test_last_piece_cannot_be_sold_twice(): void
    {
        $v = $this->variant(1);
        $other = $this->user('customer');
        $this->cart($v, 1);
        $this->cart($v, 1, $other);

        $this->placeOrder()->assertSuccessful();
        $this->placeOrder($other)->assertStatus(422);

        $this->assertSame(0, $v->fresh()->stock_qty);
    }

    public function test_cancel_returns_stock(): void
    {
        $v = $this->variant(5);
        $this->cart($v, 2);
        $this->placeOrder()->assertSuccessful();
        $order = Order::latest('id')->first();

        $this->actingAs($this->customer)->postJson("/api/orders/{$order->id}/cancel", ['reason' => 'غيرت رأيي'])->assertOk();

        $this->assertSame(5, $v->fresh()->stock_qty);
    }

    public function test_returned_then_cancelled_restocks_only_once(): void
    {
        $v = $this->variant(5);
        $this->cart($v, 2);
        $this->placeOrder()->assertSuccessful();
        $order = Order::latest('id')->first();
        $order->update(['status' => 'failed_delivery']);

        $delivery = app(OrderDeliveryService::class);
        $delivery->transition($order->fresh(), 'returned');
        $delivery->transition($order->fresh(), 'cancelled');

        $this->assertSame(5, $v->fresh()->stock_qty);
    }

    public function test_product_with_one_variant_uses_it_when_none_chosen(): void
    {
        $v = $this->variant(4);
        $this->cart(null, 3);

        $this->placeOrder()->assertSuccessful();

        $this->assertSame(1, $v->fresh()->stock_qty);
    }

    public function test_product_with_many_variants_needs_a_choice(): void
    {
        $this->variant(4, 'S');
        $this->variant(4, 'M');
        $this->cart(null, 1);

        $this->placeOrder()->assertStatus(422)->assertJsonPath('errors.stock.0', 'اختاري اللون والمقاس لـ «فستان» قبل تأكيد الطلب.');
    }

    public function test_old_orders_without_reservation_are_not_restocked(): void
    {
        $v = $this->variant(5);
        $this->cart($v, 2);
        $this->placeOrder()->assertSuccessful();
        $order = Order::latest('id')->first();
        $order->items()->update(['stock_reserved' => false]);   // متل طلب انعمل قبل هالتعديل

        app(OrderDeliveryService::class)->transition($order->fresh(), 'cancelled');

        $this->assertSame(3, $v->fresh()->stock_qty);
    }
}
