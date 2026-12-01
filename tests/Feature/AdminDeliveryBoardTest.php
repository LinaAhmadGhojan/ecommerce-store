<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** D5 — لوحة التوصيل: أعمدة المراحل، المندوب، المبلغ المطلوب تحصيله، والخطوة التالية. */
class AdminDeliveryBoardTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $name): User
    {
        return User::create([
            'name' => $name, 'email' => uniqid($role).'@wasla.test', 'password' => Hash::make('x'),
            'role_id' => Role::where('name', $role)->value('id'), 'is_active' => true,
        ]);
    }

    private function order(User $c, string $status, ?int $driverId = null, ?string $payment = null, ?string $at = null): int
    {
        $at ??= now()->toDateTimeString();
        Schema::disableForeignKeyConstraints();
        $id = DB::table('orders')->insertGetId([
            'user_id' => $c->id, 'vendor_id' => 1, 'shipping_address_id' => 1, 'driver_id' => $driverId,
            'status' => $status, 'subtotal' => 50000, 'total' => 50000, 'created_at' => $at, 'updated_at' => $at,
        ]);
        if ($payment) {
            DB::table('payments')->insert(['order_id' => $id, 'payment_method' => 'cash_on_delivery', 'amount' => 50000, 'status' => $payment, 'created_at' => $at, 'updated_at' => $at]);
        }
        Schema::enableForeignKeyConstraints();

        return $id;
    }

    public function test_board_groups_orders_by_stage_with_next_step_and_cash(): void
    {
        $this->seed(RoleSeeder::class);
        $c = $this->user('customer', 'سارة');
        $driver = $this->user('driver', 'أبو أحمد');

        $this->order($c, 'preparing');
        $this->order($c, 'out_for_delivery', $driver->id, 'pending');
        $this->order($c, 'out_for_delivery', $driver->id, 'paid');
        $this->order($c, 'failed_delivery');
        $this->order($c, 'delivered'); // منتهٍ: لا يظهر

        $staff = $this->user('staff', 'موظفة');
        $token = $staff->createToken(config('panel.token_name'), [config('panel.token_ability')], now()->addHour())->plainTextToken;

        $res = $this->withToken($token)->getJson('/api/v1/admin/delivery')->assertOk()
            ->assertJsonPath('totals.active', 4)
            ->assertJsonPath('totals.to_collect_syp', 50000) // واحد فقط غير مدفوع مع المندوب
            ->assertJsonPath('columns.0.key', 'preparing')
            ->assertJsonPath('columns.0.orders.0.primary.status', 'shipped')
            ->assertJsonPath('columns.2.count', 2)
            ->assertJsonPath('columns.2.orders.0.driver.name', 'أبو أحمد')
            ->assertJsonPath('columns.2.orders.0.primary.status', 'delivered')
            ->assertJsonPath('columns.3.count', 1);

        $this->assertSame(0, collect($res->json('columns'))->sum(fn ($col) => collect($col['orders'])->where('status', 'delivered')->count()));
    }

    public function test_accountant_has_no_delivery_board(): void
    {
        $this->seed(RoleSeeder::class);
        $acc = $this->user('accountant', 'محاسبة');
        $token = $acc->createToken(config('panel.token_name'), [config('panel.token_ability')], now()->addHour())->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/admin/delivery')->assertStatus(403);
    }
}
