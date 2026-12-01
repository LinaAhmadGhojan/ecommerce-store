<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestPayment;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** D6 — الزبائن (قائمة + كشف حساب) والمدفوعات (طابور، تأكيد، رفض، تقرير يومي). */
class AdminCustomersPaymentsTest extends TestCase
{
    use RefreshDatabase;

    private User $sara;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->sara = $this->user('customer', 'سارة', '0933111000');
    }

    private function user(string $role, string $name, ?string $phone = null): User
    {
        return User::create([
            'name' => $name, 'email' => uniqid($role).'@wasla.test', 'phone' => $phone,
            'password' => Hash::make('x'), 'role_id' => Role::where('name', $role)->value('id'), 'is_active' => true,
        ]);
    }

    private function as(string $role)
    {
        $u = $this->user($role, 'لوحة '.$role);

        return $this->withToken($u->createToken(config('panel.token_name'), [config('panel.token_ability')], now()->addHour())->plainTextToken);
    }

    private function link(User $c, string $status, int $price, ?int $basketId = null): int
    {
        return DB::table('purchase_requests')->insertGetId([
            'customer_id' => $c->id, 'status' => $status, 'final_price_syp' => $price, 'procurement_batch_id' => $basketId,
            'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
        ]);
    }

    private function linkPayment(int $prId, int $amount, string $status = 'submitted', string $method = 'sham_cash'): int
    {
        return DB::table('purchase_request_payments')->insertGetId([
            'purchase_request_id' => $prId, 'amount_syp' => $amount, 'method' => $method, 'status' => $status,
            'receipt_path' => 'receipts/r.jpg', 'submitted_at' => now(), 'confirmed_at' => $status === 'confirmed' ? now() : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function storeOrder(User $c, string $status, int $total, string $payStatus, bool $receipt = true): array
    {
        Schema::disableForeignKeyConstraints();
        $id = DB::table('orders')->insertGetId([
            'user_id' => $c->id, 'vendor_id' => 1, 'shipping_address_id' => 1, 'status' => $status,
            'subtotal' => $total, 'total' => $total, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $pid = DB::table('payments')->insertGetId([
            'order_id' => $id, 'payment_method' => 'sham_cash', 'amount' => $total, 'status' => $payStatus,
            'receipt_path' => $receipt ? 'receipts/o.jpg' : null, 'receipt_uploaded_at' => $receipt ? now() : null,
            'paid_at' => $payStatus === 'paid' ? now() : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();

        return [$id, $pid];
    }

    // ── المدفوعات ────────────────────────────────────

    public function test_queue_lists_waiting_link_and_store_payments_oldest_first(): void
    {
        $pr = $this->link($this->sara, 'customer_approved', 10000);
        $this->linkPayment($pr, 4000);
        $this->storeOrder($this->sara, 'pending', 20000, 'pending');
        $this->storeOrder($this->sara, 'pending', 5000, 'pending', false); // بلا إيصال: لا يظهر

        $this->as('accountant')->getJson('/api/v1/admin/payments')->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.kind', 'link')
            ->assertJsonPath('data.0.customer.name', 'سارة')
            ->assertJsonPath('data.0.method_label', 'شام كاش')
            ->assertJsonPath('data.1.kind', 'store');
    }

    public function test_confirming_a_deposit_does_not_mark_order_paid(): void
    {
        $pr = $this->link($this->sara, 'customer_approved', 10000);
        $pay = $this->linkPayment($pr, 4000);

        $this->as('accountant')->postJson("/api/v1/admin/payments/link/{$pay}/confirm")->assertOk();

        $this->assertSame('confirmed', PurchaseRequestPayment::find($pay)->status);
        $this->assertSame('customer_approved', PurchaseRequest::find($pr)->status);
        $this->assertSame('تم تأكيد دفعتك ✓', $this->sara->notifications()->first()->data['title']);
    }

    public function test_full_payment_marks_standalone_link_paid(): void
    {
        $pr = $this->link($this->sara, 'customer_approved', 10000);
        $this->linkPayment($pr, 4000, 'confirmed');
        $pay = $this->linkPayment($pr, 6000);

        $this->as('accountant')->postJson("/api/v1/admin/payments/link/{$pay}/confirm")->assertOk();

        $this->assertSame('paid', PurchaseRequest::find($pr)->status);
    }

    public function test_basket_order_status_never_changes_on_payment(): void
    {
        $basket = DB::table('procurement_batches')->insertGetId(['reference' => 'B-1', 'title' => 'سلة', 'status' => 'closed', 'created_at' => now(), 'updated_at' => now()]);
        $pr = $this->link($this->sara, 'purchasing', 10000, $basket);
        $pay = $this->linkPayment($pr, 10000);

        $this->as('accountant')->postJson("/api/v1/admin/payments/link/{$pay}/confirm")->assertOk();

        $this->assertSame('purchasing', PurchaseRequest::find($pr)->status);
    }

    public function test_confirming_store_payment_starts_preparing(): void
    {
        [$order, $pay] = $this->storeOrder($this->sara, 'pending', 20000, 'pending');

        $this->as('accountant')->postJson("/api/v1/admin/payments/store/{$pay}/confirm")->assertOk();

        $this->assertSame('preparing', Order::find($order)->status);
        $this->assertSame('paid', DB::table('payments')->where('id', $pay)->value('status'));
    }

    public function test_reject_requires_reason_and_tells_customer(): void
    {
        $pr = $this->link($this->sara, 'customer_approved', 10000);
        $pay = $this->linkPayment($pr, 4000);
        $api = $this->as('accountant');

        $api->postJson("/api/v1/admin/payments/link/{$pay}/reject")->assertStatus(422)->assertJsonValidationErrors('reason');
        $api->postJson("/api/v1/admin/payments/link/{$pay}/reject", ['reason' => 'الإيصال غير واضح'])->assertOk();

        $this->assertSame('rejected', PurchaseRequestPayment::find($pay)->status);
        $this->assertStringContainsString('الإيصال غير واضح', $this->sara->notifications()->first()->data['body']);
    }

    public function test_rejected_store_receipt_is_cleared_for_reupload(): void
    {
        [, $pay] = $this->storeOrder($this->sara, 'pending', 20000, 'pending');

        $this->as('accountant')->postJson("/api/v1/admin/payments/store/{$pay}/reject", ['reason' => 'المبلغ ناقص'])->assertOk();

        $this->assertNull(DB::table('payments')->where('id', $pay)->value('receipt_path'));
    }

    public function test_payment_cannot_be_reviewed_twice(): void
    {
        $pr = $this->link($this->sara, 'customer_approved', 10000);
        $pay = $this->linkPayment($pr, 4000);
        $api = $this->as('accountant');

        $api->postJson("/api/v1/admin/payments/link/{$pay}/confirm")->assertOk();
        $api->postJson("/api/v1/admin/payments/link/{$pay}/confirm")->assertStatus(422);
        $api->postJson("/api/v1/admin/payments/link/{$pay}/reject", ['reason' => 'x'])->assertStatus(422);
    }

    public function test_daily_report_by_method(): void
    {
        $pr = $this->link($this->sara, 'customer_approved', 50000);
        $this->linkPayment($pr, 3000, 'confirmed', 'cash');
        $this->linkPayment($pr, 7000, 'confirmed', 'sham_cash');
        $this->linkPayment($pr, 1000); // بانتظار
        $this->storeOrder($this->sara, 'preparing', 20000, 'paid');

        $res = $this->as('accountant')->getJson('/api/v1/admin/payments/daily')->assertOk()
            ->assertJsonPath('confirmed_total_syp', 30000)
            ->assertJsonPath('confirmed_count', 3)
            ->assertJsonPath('waiting_count', 1);

        $byMethod = collect($res->json('by_method'))->keyBy('method');
        $this->assertSame(27000, $byMethod['sham_cash']['amount_syp']);
        $this->assertSame(3000, $byMethod['cash']['amount_syp']);
    }

    public function test_staff_cannot_open_payments(): void
    {
        $this->as('staff')->getJson('/api/v1/admin/payments')->assertStatus(403);
    }

    // ── الزبائن ───────────────────────────────────────

    public function test_customer_list_shows_balance_debtors_first(): void
    {
        $hiba = $this->user('customer', 'هبة', '0944');
        $pr = $this->link($this->sara, 'purchasing', 10000);
        $this->linkPayment($pr, 4000, 'confirmed');
        $this->link($hiba, 'cancelled', 99999); // ملغي لا يُحسب

        $this->as('staff')->getJson('/api/v1/admin/customers')->assertOk()
            ->assertJsonPath('data.0.name', 'سارة')
            ->assertJsonPath('data.0.due_syp', 10000)
            ->assertJsonPath('data.0.paid_syp', 4000)
            ->assertJsonPath('data.0.balance_syp', 6000)
            ->assertJsonPath('data.1.balance_syp', 0);

        $this->as('staff')->getJson('/api/v1/admin/customers?q=111000')->assertJsonPath('meta.total', 1);
    }

    public function test_statement_has_running_balance(): void
    {
        $pr = $this->link($this->sara, 'purchasing', 10000);
        $this->linkPayment($pr, 4000, 'confirmed');
        $this->storeOrder($this->sara, 'delivered', 20000, 'paid');

        $res = $this->as('staff')->getJson("/api/v1/admin/customers/{$this->sara->id}")->assertOk()
            ->assertJsonPath('customer.name', 'سارة')
            ->assertJsonPath('summary.due_syp', 30000)
            ->assertJsonPath('summary.paid_syp', 24000)
            ->assertJsonPath('summary.balance_syp', 6000);

        $this->assertSame(6000, $res->json('entries.0.balance_syp')); // الأحدث أولاً = الرصيد الحالي
        $this->assertCount(4, $res->json('entries'));
    }

    public function test_edit_customer_phone_must_be_unique(): void
    {
        $this->user('customer', 'هبة', '0944555666');
        $api = $this->as('staff');

        $api->patchJson("/api/v1/admin/customers/{$this->sara->id}", ['phone' => '0944-555-666'])->assertStatus(422);
        $api->patchJson("/api/v1/admin/customers/{$this->sara->id}", ['name' => 'سارة محمد', 'phone' => '0933 000 111'])->assertOk()
            ->assertJsonPath('customer.phone', '0933000111')
            ->assertJsonPath('customer.name', 'سارة محمد');
    }

    public function test_staff_member_is_not_a_customer(): void
    {
        $staff = $this->user('staff', 'موظفة');

        $this->as('admin')->getJson("/api/v1/admin/customers/{$staff->id}")->assertNotFound();
    }
}
