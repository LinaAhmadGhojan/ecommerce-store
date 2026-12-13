<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use App\Services\Delivery\OrderDeliveryService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * WP-01 — الأمان العاجل: كل زبونة بتشوف طلباتها بس، رمز الاستلام بيأكده المندوب مو الزبونة،
 * وفي حد لمحاولات OTP.
 */
class OrderSecurityTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->owner = $this->user('customer');
    }

    private function user(string $role): User
    {
        return User::create([
            'name' => 'مستخدم '.$role, 'email' => uniqid($role).'@wasla.test', 'phone' => (string) random_int(100000000, 999999999),
            'password' => Hash::make('secret-pass'), 'role_id' => Role::where('name', $role)->value('id'), 'is_active' => true,
        ]);
    }

    private function order(array $extra = []): Order
    {
        Schema::disableForeignKeyConstraints();
        $id = DB::table('orders')->insertGetId($extra + [
            'user_id' => $this->owner->id, 'vendor_id' => 1, 'shipping_address_id' => 1,
            'status' => 'pending', 'subtotal' => 40000, 'total' => 45000, 'shipping_cost' => 5000,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();

        return Order::findOrFail($id);
    }

    public function test_customer_cannot_open_another_customers_order(): void
    {
        $order = $this->order();
        $stranger = $this->user('customer');

        $this->actingAs($stranger)->getJson("/api/orders/{$order->id}")->assertForbidden();
        $this->actingAs($stranger)->getJson("/api/orders/{$order->id}/tracking")->assertForbidden();
        $this->actingAs($stranger)->getJson("/api/orders/{$order->id}/invoice")->assertForbidden();
        $this->actingAs($stranger)->postJson("/api/orders/{$order->id}/cancel")->assertForbidden();
    }

    public function test_policy_allows_owner_driver_and_panel_staff_only(): void
    {
        $driver = $this->user('driver');
        $order = $this->order(['driver_id' => $driver->id]);

        $this->assertTrue($this->owner->can('view', $order));
        $this->assertTrue($driver->can('view', $order));
        $this->assertTrue($this->user('admin')->can('view', $order));
        $this->assertTrue($this->user('staff')->can('view', $order));
        $this->assertFalse($this->user('customer')->can('view', $order));
        $this->assertFalse($this->user('driver')->can('view', $order));   // مندوب مو مسند
        $this->assertFalse($this->user('seller')->can('update', $order)); // بائع مو صاحب المتجر
    }

    public function test_customer_cannot_confirm_her_own_delivery_otp(): void
    {
        $driver = $this->user('driver');
        $order = $this->order(['driver_id' => $driver->id, 'status' => 'out_for_delivery', 'delivery_otp' => '4821']);

        $this->actingAs($this->owner)->postJson("/api/orders/{$order->id}/verify-otp", ['otp' => '4821'])->assertForbidden();
        $this->actingAs($driver)->postJson("/api/orders/{$order->id}/verify-otp", ['otp' => '4821'])->assertOk();
        $this->assertNotNull($order->fresh()->delivery_otp_verified_at);
    }

    public function test_delivery_otp_locks_after_five_wrong_attempts(): void
    {
        $order = $this->order(['status' => 'out_for_delivery', 'delivery_otp' => '4821']);
        $service = app(OrderDeliveryService::class);

        for ($i = 0; $i < OrderDeliveryService::MAX_OTP_ATTEMPTS; $i++) {
            try {
                $service->verifyOtp($order->fresh(), '0000');
            } catch (\Illuminate\Validation\ValidationException) {
            }
        }

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->expectExceptionMessage('تجاوزت عدد المحاولات');
        $service->verifyOtp($order->fresh(), '4821');   // حتى الرمز الصحيح ما بيمشي بعد القفل
    }

    public function test_otp_endpoints_are_rate_limited(): void
    {
        RateLimiter::clear('otp-m:0933000111');
        $codes = [];
        for ($i = 0; $i < 7; $i++) {
            $codes[] = $this->postJson('/api/auth/otp/verify', ['phone' => '0933000111', 'code' => '000000'])->status();
        }

        $this->assertNotContains(429, array_slice($codes, 0, 5));
        $this->assertSame(429, $codes[6]);
    }

    public function test_login_is_rate_limited(): void
    {
        $codes = [];
        for ($i = 0; $i < 12; $i++) {
            $codes[] = $this->postJson('/api/auth/login', ['email' => 'x@wasla.test', 'password' => 'wrong'])->status();
        }

        $this->assertSame(429, end($codes));
    }
}
