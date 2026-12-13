<?php

namespace Tests\Feature;

use App\Models\CommissionEntry;
use App\Models\ExchangeRate;
use App\Models\Marketer;
use App\Models\Order;
use App\Models\PurchaseRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Delivery\OrderDeliveryService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

/** المسوّقات: الربط، العمولة 5% (معلّقة ← متاحة ← ملغاة)، المحفظة، السحب، التصحيح. */
class AdminMarketersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Marketer $nour;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        ExchangeRate::create(['from_currency' => 'AED', 'to_currency' => 'SYP', 'rate' => 40, 'product_fee_aed' => 75, 'accessory_fee_aed' => 50, 'is_current' => true]);
        $this->admin = $this->user('admin', 'المديرة');
        $this->nour = Marketer::create(['name' => 'نور', 'code' => 'NOUR', 'commission_percent' => 5]);
    }

    private function user(string $role, string $name, ?int $marketerId = null): User
    {
        return User::create([
            'name' => $name, 'email' => uniqid($role).'@wasla.test', 'password' => Hash::make('x'),
            'role_id' => Role::where('name', $role)->value('id'), 'is_active' => true, 'marketer_id' => $marketerId,
        ]);
    }

    private function as(User $u)
    {
        return $this->withToken($u->createToken(config('panel.token_name'), [config('panel.token_ability')], now()->addHour())->plainTextToken);
    }

    /** سلة مسكّرة فيها زبونة نور (100,000) وزبونة بلا مسوّقة (50,000) */
    private function closedBasket(): int
    {
        $api = $this->as($this->admin);
        $id = $api->postJson('/api/v1/admin/baskets', ['title' => 'سلة', 'exchange_rate' => 38])->json('basket.id');
        $sara = $this->user('customer', 'سارة', $this->nour->id);
        $reem = $this->user('customer', 'ريم');
        $api->postJson("/api/v1/admin/baskets/$id/customers", ['customer_id' => $sara->id, 'items' => [['price_syp' => 100000]]])->assertCreated();
        $api->postJson("/api/v1/admin/baskets/$id/customers", ['customer_id' => $reem->id, 'items' => [['price_syp' => 50000]]])->assertCreated();
        $api->patchJson("/api/v1/admin/baskets/$id", ['cartons_count' => 1])->assertOk();
        $api->postJson("/api/v1/admin/baskets/$id/close")->assertOk();

        return $id;
    }

    // ── العمولات ──────────────────────────────────────

    public function test_basket_close_creates_pending_commission_only_for_referred_customers(): void
    {
        $this->closedBasket();

        $this->assertSame(1, CommissionEntry::count());
        $e = CommissionEntry::first();
        $this->assertSame(CommissionEntry::STATUS_PENDING, $e->status);
        $this->assertEquals(5000, $e->amount_syp);   // 5% من 100,000
        $this->assertEquals(100000, $e->base_syp);

        $this->as($this->admin)->getJson('/api/v1/admin/marketers')->assertOk()
            ->assertJsonPath('data.0.pending_syp', 5000)
            ->assertJsonPath('data.0.available_syp', 0)
            ->assertJsonPath('data.0.customers_count', 1);
    }

    public function test_ready_stage_makes_commission_available(): void
    {
        $id = $this->closedBasket();
        $this->as($this->admin)->postJson("/api/v1/admin/baskets/$id/stages", ['stage' => 'ready'])->assertOk();

        $this->as($this->admin)->getJson("/api/v1/admin/marketers/{$this->nour->id}")->assertOk()
            ->assertJsonPath('balance.available_syp', 5000)
            ->assertJsonPath('balance.pending_syp', 0)
            ->assertJsonPath('entries.0.status', 'available')
            ->assertJsonPath('entries.0.balance_syp', 5000);
    }

    public function test_store_order_commission_on_delivery_and_cancelled_on_return(): void
    {
        $c = $this->user('customer', 'هبة', $this->nour->id);
        Schema::disableForeignKeyConstraints();
        $oid = DB::table('orders')->insertGetId([
            'user_id' => $c->id, 'vendor_id' => 1, 'shipping_address_id' => 1, 'status' => 'out_for_delivery',
            'subtotal' => 60000, 'discount_amount' => 10000, 'shipping_cost' => 5000, 'total' => 55000,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();
        $delivery = app(OrderDeliveryService::class);

        $delivery->transition(Order::find($oid), 'delivered', $this->admin);
        $e = CommissionEntry::firstOrFail();
        $this->assertEquals(2500, $e->amount_syp);    // 5% من (60,000 − 10,000) بلا التوصيل
        $this->assertSame('available', $e->status);

        // تسليم مكرّر لا يُنشئ عمولة ثانية
        app(\App\Services\Marketing\CommissionService::class)->onStoreOrderStatus(Order::find($oid), 'delivered');
        $this->assertSame(1, CommissionEntry::count());

        app(\App\Services\Marketing\CommissionService::class)->onStoreOrderStatus(Order::find($oid), 'returned');
        $this->assertSame('cancelled', $e->fresh()->status);
    }

    public function test_inactive_marketer_earns_nothing(): void
    {
        $this->nour->update(['is_active' => false]);
        $this->closedBasket();

        $this->assertSame(0, CommissionEntry::count());
    }

    // ── المحفظة ───────────────────────────────────────

    public function test_payout_cannot_exceed_available_and_is_recorded(): void
    {
        $id = $this->closedBasket();
        $api = $this->as($this->admin);
        $api->postJson("/api/v1/admin/baskets/$id/stages", ['stage' => 'ready']);

        $api->postJson("/api/v1/admin/marketers/{$this->nour->id}/payouts", ['amount_syp' => 6000, 'method' => 'sham_cash'])
            ->assertStatus(422)->assertJsonPath('errors.amount_syp.0', fn ($m) => str_contains($m, '5,000'));

        $api->postJson("/api/v1/admin/marketers/{$this->nour->id}/payouts", ['amount_syp' => 3000, 'method' => 'sham_cash', 'reference' => 'TX-77'])->assertOk()
            ->assertJsonPath('balance.available_syp', 2000)
            ->assertJsonPath('balance.paid_syp', 3000)
            ->assertJsonPath('entries.0.kind', 'payout')
            ->assertJsonPath('entries.0.amount_syp', -3000);
    }

    public function test_adjustment_needs_reason_and_changes_balance(): void
    {
        $api = $this->as($this->admin);

        $api->postJson("/api/v1/admin/marketers/{$this->nour->id}/adjustments", ['amount_syp' => 1000])->assertStatus(422);
        $api->postJson("/api/v1/admin/marketers/{$this->nour->id}/adjustments", ['amount_syp' => 1000, 'reason' => 'مكافأة أول شهر'])->assertOk()
            ->assertJsonPath('balance.available_syp', 1000)
            ->assertJsonPath('entries.0.by', 'المديرة');
        $api->postJson("/api/v1/admin/marketers/{$this->nour->id}/adjustments", ['amount_syp' => -5000, 'reason' => 'خصم'])->assertStatus(422);
    }

    public function test_ledger_entries_cannot_be_deleted_or_rewritten(): void
    {
        $e = $this->nour->entries()->create(['kind' => 'adjustment', 'status' => 'posted', 'amount_syp' => 100, 'note' => 'x']);

        $this->expectException(LogicException::class);
        $e->update(['amount_syp' => 99999]);
    }

    public function test_ledger_entry_delete_is_blocked(): void
    {
        $e = $this->nour->entries()->create(['kind' => 'adjustment', 'status' => 'posted', 'amount_syp' => 100, 'note' => 'x']);

        $this->expectException(LogicException::class);
        $e->delete();
    }

    // ── المسوّقات والربط ──────────────────────────────

    public function test_create_marketer_with_auto_code_and_unique_phone(): void
    {
        $api = $this->as($this->admin);

        $res = $api->postJson('/api/v1/admin/marketers', ['name' => 'ليلى', 'phone' => '0933-111-222'])->assertCreated();
        $this->assertMatchesRegularExpression('/^W\d{4}$/', $res->json('marketer.code'));
        $this->assertEquals(5, $res->json('marketer.commission_percent'));

        $api->postJson('/api/v1/admin/marketers', ['name' => 'أخرى', 'phone' => '0933111222'])->assertStatus(422);
        $api->postJson('/api/v1/admin/marketers', ['name' => 'ثالثة', 'code' => 'nour'])->assertStatus(422);
    }

    public function test_staff_links_customer_once_and_only_admin_changes_it(): void
    {
        $c = $this->user('customer', 'رنا');
        $other = Marketer::create(['name' => 'سما', 'code' => 'SAMA']);
        $staff = $this->user('staff', 'موظفة');

        $this->as($staff)->putJson("/api/v1/admin/customers/{$c->id}/marketer", ['marketer_id' => $this->nour->id])->assertOk()
            ->assertJsonPath('marketer.name', 'نور');

        $this->app['auth']->forgetGuards();
        $this->as($staff)->putJson("/api/v1/admin/customers/{$c->id}/marketer", ['marketer_id' => $other->id])->assertStatus(422);

        $this->app['auth']->forgetGuards();
        $this->as($this->admin)->putJson("/api/v1/admin/customers/{$c->id}/marketer", ['marketer_id' => $other->id])->assertOk()
            ->assertJsonPath('marketer.name', 'سما');
    }

    public function test_staff_has_no_marketer_wallets(): void
    {
        $this->as($this->user('staff', 'موظفة'))->getJson('/api/v1/admin/marketers')->assertStatus(403);
        $this->app['auth']->forgetGuards();
        $this->as($this->user('accountant', 'محاسبة'))->getJson('/api/v1/admin/marketers')->assertOk();
    }
}
