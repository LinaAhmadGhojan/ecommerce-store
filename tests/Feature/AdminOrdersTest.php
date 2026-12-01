<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * D5 — الطلبات: قائمة موحّدة بفلاتر وترقيم، تفاصيل، انتقالات الحالة المسموحة فقط، إسناد مندوب.
 */
class AdminOrdersTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->customer = $this->user('customer', 'ريم الزبونة', '0933222111');
    }

    private function user(string $role, string $name, ?string $phone = null, bool $active = true): User
    {
        return User::create([
            'name' => $name, 'email' => uniqid($role).'@wasla.test', 'phone' => $phone,
            'password' => Hash::make('secret-pass'), 'role_id' => Role::where('name', $role)->value('id'), 'is_active' => $active,
        ]);
    }

    private function as(string $role)
    {
        $u = $this->user($role, 'لوحة '.$role);

        return $this->withToken($u->createToken(config('panel.token_name'), [config('panel.token_ability')], now()->addHour())->plainTextToken);
    }

    private function storeOrder(string $status = 'pending', ?string $at = null): int
    {
        $at ??= now()->toDateTimeString();
        Schema::disableForeignKeyConstraints();
        $id = DB::table('orders')->insertGetId([
            'user_id' => $this->customer->id, 'vendor_id' => 1, 'shipping_address_id' => 1,
            'status' => $status, 'subtotal' => 40000, 'total' => 45000, 'shipping_cost' => 5000,
            'created_at' => $at, 'updated_at' => $at,
        ]);
        Schema::enableForeignKeyConstraints();

        return $id;
    }

    private function link(string $status = 'pending', ?string $at = null): int
    {
        $at ??= now()->toDateTimeString();

        return DB::table('purchase_requests')->insertGetId([
            'customer_id' => $this->customer->id, 'status' => $status, 'final_price_syp' => 9000, 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    private function express(string $status = 'pending', ?string $at = null): int
    {
        $at ??= now()->toDateTimeString();

        return DB::table('express_errand_requests')->insertGetId([
            'user_id' => $this->customer->id, 'reference' => 'EX-'.uniqid(), 'items' => json_encode([['name' => 'دواء', 'quantity' => 2]]),
            'delivery_address' => 'اللاذقية', 'contact_phone' => '0933', 'status' => $status, 'quote_total_syp' => 3000,
            'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    // ── القائمة ───────────────────────────────────────

    public function test_admin_sees_all_three_types_newest_first(): void
    {
        $this->storeOrder('pending', now()->subHours(3)->toDateTimeString());
        $this->link('pending', now()->subHours(2)->toDateTimeString());
        $this->express('pending', now()->subHour()->toDateTimeString());

        $res = $this->as('admin')->getJson('/api/v1/admin/orders')->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.type', 'express')
            ->assertJsonPath('data.1.type', 'links')
            ->assertJsonPath('data.2.type', 'store')
            ->assertJsonPath('data.2.customer.name', 'ريم الزبونة')
            ->assertJsonPath('data.2.amount_syp', 45000);

        $this->assertCount(3, $res->json('types'));
    }

    public function test_active_filter_hides_finished_orders(): void
    {
        $this->storeOrder('delivered');
        $this->storeOrder('preparing');
        $this->express('cancelled');

        $this->as('admin')->getJson('/api/v1/admin/orders')->assertJsonPath('meta.total', 1);
        $this->as('admin')->getJson('/api/v1/admin/orders?status=all')->assertJsonPath('meta.total', 3);
        $this->as('admin')->getJson('/api/v1/admin/orders?status=finished')->assertJsonPath('meta.total', 2);
    }

    public function test_type_status_and_late_filters(): void
    {
        $this->storeOrder('pending', now()->subDays(2)->toDateTimeString()); // متأخر (24 ساعة)
        $this->storeOrder('pending');
        $this->express('pending', now()->subHours(3)->toDateTimeString());   // متأخر (ساعتان)

        $this->as('admin')->getJson('/api/v1/admin/orders?type=store')->assertJsonPath('meta.total', 2);
        $this->as('admin')->getJson('/api/v1/admin/orders?late=1')->assertJsonPath('meta.total', 2);
        $res = $this->as('admin')->getJson('/api/v1/admin/orders?type=store&late=1')->assertJsonPath('meta.total', 1);
        $this->assertTrue($res->json('data.0.is_late'));
    }

    public function test_search_by_name_phone_or_number(): void
    {
        $id = $this->storeOrder();
        $other = $this->user('customer', 'هبة', '0944999888');
        DB::table('purchase_requests')->insert(['customer_id' => $other->id, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

        $this->as('admin')->getJson('/api/v1/admin/orders?q=ريم')->assertJsonPath('meta.total', 1);
        $this->as('admin')->getJson('/api/v1/admin/orders?q=999888')->assertJsonPath('data.0.customer.name', 'هبة');
        $this->as('admin')->getJson("/api/v1/admin/orders?q={$id}&type=store")->assertJsonPath('data.0.id', $id);
    }

    public function test_pagination(): void
    {
        for ($i = 0; $i < 25; $i++) {
            $this->storeOrder();
        }

        $this->as('admin')->getJson('/api/v1/admin/orders?per_page=10&page=3')->assertOk()
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonCount(5, 'data');
    }

    public function test_staff_sees_store_links_and_express(): void
    {
        $this->storeOrder();
        $this->express();

        $this->as('staff')->getJson('/api/v1/admin/orders')->assertJsonPath('meta.total', 2);
    }

    public function test_accountant_has_no_orders_screen(): void
    {
        $this->storeOrder();

        $this->as('accountant')->getJson('/api/v1/admin/orders')->assertStatus(403);
    }

    // ── التفاصيل والانتقالات ─────────────────────────

    public function test_store_order_detail_shows_only_allowed_next_steps(): void
    {
        $id = $this->storeOrder('pending');

        $this->as('admin')->getJson("/api/v1/admin/orders/store/{$id}")->assertOk()
            ->assertJsonPath('order.total_syp', 45000)
            ->assertJsonPath('customer.phone', '0933222111')
            ->assertJsonPath('next.*.status', ['preparing', 'cancelled']);
    }

    public function test_store_status_moves_forward_and_records_timeline(): void
    {
        $id = $this->storeOrder('pending');
        $api = $this->as('staff');

        $api->postJson("/api/v1/admin/orders/store/{$id}/status", ['status' => 'preparing'])->assertOk()
            ->assertJsonPath('order.status', 'preparing');
        $api->postJson("/api/v1/admin/orders/store/{$id}/status", ['status' => 'shipped', 'note' => 'مع القدموس'])->assertOk();

        $order = Order::findOrFail($id);
        $this->assertSame('shipped', $order->status);
        $this->assertNotNull($order->tracking_number);
        $this->assertTrue($order->deliveryEvents()->where('note', 'مع القدموس')->exists());
    }

    public function test_forbidden_jump_is_rejected(): void
    {
        $id = $this->storeOrder('pending');

        $this->as('admin')->postJson("/api/v1/admin/orders/store/{$id}/status", ['status' => 'delivered'])
            ->assertStatus(422)->assertJsonValidationErrors('status');
        $this->assertSame('pending', Order::find($id)->status);
    }

    public function test_admin_can_mark_delivered_without_otp(): void
    {
        $id = $this->storeOrder('out_for_delivery');

        $this->as('admin')->postJson("/api/v1/admin/orders/store/{$id}/status", ['status' => 'delivered'])->assertOk()
            ->assertJsonPath('order.status', 'delivered');
    }

    public function test_failed_delivery_requires_reason(): void
    {
        $id = $this->storeOrder('out_for_delivery');
        $api = $this->as('admin');

        $api->postJson("/api/v1/admin/orders/store/{$id}/status", ['status' => 'failed_delivery'])->assertStatus(422)->assertJsonValidationErrors('failure_reason');
        $api->postJson("/api/v1/admin/orders/store/{$id}/status", ['status' => 'failed_delivery', 'failure_reason' => 'customer_absent'])->assertOk()
            ->assertJsonPath('order.failure_reason', 'الزبون غير موجود');
    }

    public function test_assign_active_driver_only(): void
    {
        $id = $this->storeOrder('preparing');
        $driver = $this->user('driver', 'أبو أحمد', '0955');
        $off = $this->user('driver', 'موقوف', null, false);
        $notDriver = $this->user('customer', 'ليست مندوبة');
        $api = $this->as('admin');

        $api->getJson('/api/v1/admin/orders/drivers')->assertOk()->assertJsonCount(1, 'data');
        $api->postJson("/api/v1/admin/orders/store/{$id}/driver", ['driver_id' => $off->id])->assertStatus(422);
        $api->postJson("/api/v1/admin/orders/store/{$id}/driver", ['driver_id' => $notDriver->id])->assertStatus(422);
        $api->postJson("/api/v1/admin/orders/store/{$id}/driver", ['driver_id' => $driver->id])->assertOk()
            ->assertJsonPath('driver.name', 'أبو أحمد');
    }

    public function test_express_flow_notifies_customer_and_blocks_skips(): void
    {
        $id = $this->express('pending');
        $api = $this->as('admin');

        $api->postJson("/api/v1/admin/orders/express/{$id}/status", ['status' => 'delivered'])->assertStatus(422);
        $api->postJson("/api/v1/admin/orders/express/{$id}/status", ['status' => 'accepted'])->assertOk()
            ->assertJsonPath('order.status', 'accepted')
            ->assertJsonPath('next.*.status', ['shopping', 'cancelled']);

        $this->assertSame('قبلنا طلب الإكسبرس', $this->customer->notifications()->first()->data['title']);
    }

    public function test_express_detail_shows_items_quote_and_arabic_labels(): void
    {
        $id = DB::table('express_errand_requests')->insertGetId([
            'user_id' => $this->customer->id, 'reference' => 'MSH-1', 'service_type' => 'local_errand', 'category' => 'grocery', 'urgency' => 'urgent',
            'items' => json_encode([['name' => 'موز', 'qty' => '1 كيلو'], ['name' => 'خبز', 'qty' => '2'], ['name' => '', 'qty' => '']]),
            'quote_breakdown' => json_encode(['lines' => [['label' => 'أجور مشوار · بقالة', 'amount_syp' => 20000]], 'disclaimer' => 'الفاتورة عند الاستلام']),
            'quote_total_syp' => 20000, 'delivery_address' => 'اللاذقية', 'contact_phone' => '0933', 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->as('admin')->getJson("/api/v1/admin/orders/express/{$id}")->assertOk()
            ->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.name', 'موز')
            ->assertJsonPath('items.0.variant', '1 كيلو')
            ->assertJsonPath('quote.lines.0.amount_syp', 20000)
            ->assertJsonPath('quote.total_syp', 20000)
            ->assertJsonPath('order.service_type', 'مشوار (شراء وتوصيل)')
            ->assertJsonPath('order.category', 'بقالة')
            ->assertJsonPath('order.urgency', 'مستعجل');
    }

    public function test_link_detail_shows_basket_and_balance(): void
    {
        $id = $this->link('purchasing');
        DB::table('purchase_request_payments')->insert(['purchase_request_id' => $id, 'amount_syp' => 4000, 'method' => 'cash', 'status' => 'confirmed', 'created_at' => now(), 'updated_at' => now()]);

        $this->as('admin')->getJson("/api/v1/admin/orders/links/{$id}")->assertOk()
            ->assertJsonPath('order.status_label', 'قيد الشراء')
            ->assertJsonPath('order.balance_syp', 5000)
            ->assertJsonPath('next', []);
    }

    public function test_staff_without_express_permission_cannot_touch_express(): void
    {
        // نسحب صلاحية الإكسبرس من دور الموظفة لهذا الاختبار
        config(['panel.roles.staff' => ['dashboard.view', 'orders.manage']]);
        $id = $this->express();

        $this->as('staff')->getJson("/api/v1/admin/orders/express/{$id}")->assertStatus(403);
        $this->as('staff')->postJson("/api/v1/admin/orders/express/{$id}/status", ['status' => 'accepted'])->assertStatus(403);
    }
}
