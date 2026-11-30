<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Admin\OverviewService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * D3.1 — أرقام الرئيسية: GET /api/v1/admin/overview
 */
class AdminOverviewTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Cache::flush();

        $this->customer = $this->userWithRole('customer', 'لينا الزبونة');
    }

    private function userWithRole(string $role, ?string $name = null): User
    {
        return User::create([
            'name' => $name ?? ucfirst($role),
            'email' => $role.'@wasla.test',
            'password' => Hash::make('secret-pass'),
            'role_id' => Role::where('name', $role)->value('id'),
            'is_active' => true,
        ]);
    }

    private function panelToken(string $role): string
    {
        $user = $this->userWithRole($role);

        return $user->createToken(config('panel.token_name'), [config('panel.token_ability')], now()->addHour())->plainTextToken;
    }

    private function storeOrder(string $status, int $total, string $at, ?string $paymentStatus = null): int
    {
        Schema::disableForeignKeyConstraints();
        $id = DB::table('orders')->insertGetId([
            'user_id' => $this->customer->id, 'vendor_id' => 1, 'shipping_address_id' => 1,
            'status' => $status, 'subtotal' => $total, 'total' => $total,
            'created_at' => $at, 'updated_at' => $at,
        ]);
        if ($paymentStatus) {
            DB::table('payments')->insert([
                'order_id' => $id, 'payment_method' => 'sham_cash', 'amount' => $total, 'status' => $paymentStatus,
                'receipt_path' => $paymentStatus === 'pending' ? 'receipts/x.jpg' : null,
                'created_at' => $at, 'updated_at' => $at,
            ]);
        }
        Schema::enableForeignKeyConstraints();

        return $id;
    }

    private function linkRequest(string $status, ?int $priceSyp, string $at, array $payments = []): int
    {
        $id = DB::table('purchase_requests')->insertGetId([
            'customer_id' => $this->customer->id, 'status' => $status, 'final_price_syp' => $priceSyp,
            'created_at' => $at, 'updated_at' => $at,
        ]);
        foreach ($payments as [$amount, $state]) {
            DB::table('purchase_request_payments')->insert([
                'purchase_request_id' => $id, 'amount_syp' => $amount, 'method' => 'cash', 'status' => $state,
                'created_at' => $at, 'updated_at' => $at,
            ]);
        }

        return $id;
    }

    private function express(string $status, string $at): void
    {
        DB::table('express_errand_requests')->insert([
            'user_id' => $this->customer->id, 'reference' => 'EX-'.uniqid(), 'items' => '[]',
            'delivery_address' => 'اللاذقية', 'contact_phone' => '0900000000', 'status' => $status,
            'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    private function basket(string $status, ?string $endsAt = null): void
    {
        DB::table('procurement_batches')->insert([
            'reference' => 'B-'.uniqid(), 'title' => 'سلة', 'status' => $status, 'ends_at' => $endsAt,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function seedScenario(): void
    {
        $now = now()->toDateTimeString();
        $old = now()->subDays(3)->toDateTimeString();
        $yesterday = now()->subDay()->subHour()->toDateTimeString();

        // متجر: 2 اليوم (واحد ملغي لا يُحسب) + واحد بانتظار التأكيد منذ 3 أيام (متأخر)
        $this->storeOrder('pending', 50000, $now, 'pending');      // دفعة بإيصال بانتظار التأكيد، باقٍ 50,000
        $this->storeOrder('cancelled', 90000, $now, 'pending');    // ملغي: لا يدخل أي رقم
        $this->storeOrder('pending', 20000, $old, 'paid');         // متأخر، مدفوع

        // روابط: واحد جديد اليوم + واحد بلا تسعير منذ يومين (متأخر) + واحد موافق عليه مع دفعات
        $this->linkRequest('pending', null, $now);
        $this->linkRequest('under_review', null, $yesterday);
        $this->linkRequest('customer_approved', 1_000_000, $old, [[300_000, 'confirmed'], [200_000, 'submitted']]);
        $this->linkRequest('cancelled', 500_000, $now);           // ملغي لا يُحسب

        // إكسبرس: واحد جديد اليوم + واحد جديد منذ 3 ساعات (متأخر بعد ساعتين)
        $this->express('pending', $now);
        $this->express('pending', now()->subHours(3)->toDateTimeString());

        // سلال: 2 مفتوحة (واحدة انتهى موعدها) + 1 بالشحن + 1 مغلقة
        $this->basket('open', now()->subDays(2)->toDateString());
        $this->basket('open', now()->addDays(3)->toDateString());
        $this->basket('shipped');
        $this->basket('closed');
    }

    public function test_admin_sees_correct_numbers(): void
    {
        $this->seedScenario();

        $res = $this->withToken($this->panelToken('admin'))->getJson('/api/v1/admin/overview')->assertOk();

        // اليوم: متجر 1 (الملغي مستثنى) + روابط 1 + إكسبرس 2 (أحدهما قبل 3 ساعات لكنه اليوم إلا بعد منتصف الليل)
        $expressToday = now()->subHours(3)->isToday() ? 2 : 1;
        $res->assertJsonPath('stats.orders_today.store', 1)
            ->assertJsonPath('stats.orders_today.links', 1)
            ->assertJsonPath('stats.orders_today.express', $expressToday)
            ->assertJsonPath('stats.orders_today.total', 2 + $expressToday)
            ->assertJsonPath('stats.open_baskets', 2)
            // روابط: 1,000,000 − 300,000 مؤكد = 700,000 (الدفعة غير المؤكدة لا تُخصم) + متجر 50,000
            ->assertJsonPath('stats.customer_balance_syp', 750_000)
            ->assertJsonPath('stats.late.store', 1)
            ->assertJsonPath('stats.late.links', 1)
            ->assertJsonPath('stats.late.express', 1)
            ->assertJsonPath('stats.late.total', 3);

        $todo = collect($res->json('todo'))->pluck('count', 'key');
        $this->assertSame(2, $todo['links_to_price']);
        $this->assertSame(2, $todo['payments_to_confirm']);   // دفعة رابط + إيصال متجر
        $this->assertSame(2, $todo['new_store_orders']);
        $this->assertSame(2, $todo['new_express']);
        $this->assertSame(1, $todo['baskets_overdue']);

        $this->assertCount(8, $res->json('recent'));
        $dates = collect($res->json('recent'))->pluck('created_at')->all();
        $sorted = $dates;
        rsort($sorted);
        $this->assertSame($sorted, $dates, 'آخر الطلبات مرتبة من الأحدث');
    }

    public function test_balance_never_goes_negative_for_overpaid_request(): void
    {
        $this->linkRequest('paid', 100_000, now()->toDateTimeString(), [[150_000, 'confirmed']]);
        $this->linkRequest('customer_approved', 40_000, now()->toDateTimeString());

        $this->withToken($this->panelToken('admin'))->getJson('/api/v1/admin/overview')
            ->assertJsonPath('stats.customer_balance_syp', 40_000);
    }

    public function test_empty_database_returns_zeros(): void
    {
        $this->withToken($this->panelToken('admin'))->getJson('/api/v1/admin/overview')
            ->assertOk()
            ->assertJsonPath('stats.orders_today.total', 0)
            ->assertJsonPath('stats.open_baskets', 0)
            ->assertJsonPath('stats.customer_balance_syp', 0)
            ->assertJsonPath('stats.late.total', 0)
            ->assertJsonPath('todo', [])
            ->assertJsonPath('recent', []);
    }

    public function test_staff_does_not_see_money_or_payment_tasks(): void
    {
        $this->seedScenario();

        $res = $this->withToken($this->panelToken('staff'))->getJson('/api/v1/admin/overview')->assertOk()
            ->assertJsonPath('stats.customer_balance_syp', null)
            ->assertJsonPath('stats.open_baskets', 2);

        $this->assertNotContains('payments_to_confirm', collect($res->json('todo'))->pluck('key'));
        $this->assertArrayNotHasKey('permission', $res->json('todo.0'));
    }

    public function test_accountant_sees_money_but_not_orders(): void
    {
        $this->seedScenario();

        $res = $this->withToken($this->panelToken('accountant'))->getJson('/api/v1/admin/overview')->assertOk()
            ->assertJsonPath('stats.customer_balance_syp', 750_000)
            ->assertJsonPath('stats.orders_today', null)
            ->assertJsonPath('stats.open_baskets', null)
            ->assertJsonPath('recent', []);

        $this->assertSame(['payments_to_confirm'], collect($res->json('todo'))->pluck('key')->all());
    }

    public function test_numbers_are_cached_for_a_minute(): void
    {
        $token = $this->panelToken('admin');
        $this->withToken($token)->getJson('/api/v1/admin/overview')->assertJsonPath('stats.open_baskets', 0);

        $this->basket('open');
        $this->withToken($token)->getJson('/api/v1/admin/overview')->assertJsonPath('stats.open_baskets', 0);

        Cache::forget(OverviewService::CACHE_KEY);
        $this->withToken($token)->getJson('/api/v1/admin/overview')->assertJsonPath('stats.open_baskets', 1);
    }

    public function test_overview_requires_a_panel_token(): void
    {
        $this->getJson('/api/v1/admin/overview')->assertStatus(401);

        $storeToken = $this->userWithRole('admin')->createToken('storefront')->plainTextToken;
        $this->withToken($storeToken)->getJson('/api/v1/admin/overview')->assertStatus(403);
    }
}
