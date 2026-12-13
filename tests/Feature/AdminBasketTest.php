<?php

namespace Tests\Feature;

use App\Models\ExchangeRate;
use App\Models\ProcurementBatch;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * D4 — السلال: الحسابات، الزبائن والقطع، الدفعات، التسكير، المراحل والموعد.
 */
class AdminBasketTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('public');

        // سعر الصرف 40 ل.س للدرهم، رسم القطعة 75 والإكسسوار 50
        ExchangeRate::create(['from_currency' => 'AED', 'to_currency' => 'SYP', 'rate' => 40, 'product_fee_aed' => 75, 'accessory_fee_aed' => 50, 'is_current' => true]);

        $this->staff = $this->user('staff', 'موظفة السلال');
        $this->token = $this->staff->createToken(config('panel.token_name'), [config('panel.token_ability')], now()->addHour())->plainTextToken;
    }

    private function user(string $role, string $name, ?string $phone = null): User
    {
        return User::create([
            'name' => $name,
            'email' => uniqid($role).'@wasla.test',
            'phone' => $phone,
            'password' => Hash::make('secret-pass'),
            'role_id' => Role::where('name', $role)->value('id'),
            'is_active' => true,
        ]);
    }

    private function api(string $method, string $uri, array $data = [])
    {
        return $this->withToken($this->token)->json($method, '/api/v1/admin/baskets'.$uri, $data);
    }

    private function newBasket(): int
    {
        return $this->api('POST', '', ['title' => 'سلة كانون', 'starts_at' => today()->toDateString(), 'ends_at' => today()->addDays(7)->toDateString(), 'exchange_rate' => ExchangeRate::current()?->rate ?? 38])
            ->assertCreated()->json('basket.id');
    }

    /** سلة المثال: زبونتان، 4 قطع، كرتونان. */
    private function exampleBasket(): array
    {
        $id = $this->newBasket();
        $sara = $this->user('customer', 'سارة', '0933000001');
        $reem = $this->user('customer', 'ريم', '0933000002');

        $this->api('POST', "/$id/customers", ['customer_id' => $sara->id, 'items' => [
            ['product_name' => 'فستان', 'price_syp' => 2500, 'price_aed' => 50, 'quantity' => 1],
            ['product_name' => 'حلق', 'price_syp' => 600, 'price_aed' => 10, 'quantity' => 1, 'kind' => 'accessory'],
        ]])->assertCreated();
        $this->api('POST', "/$id/customers", ['customer_id' => $reem->id, 'items' => [
            ['product_name' => 'بلوزة', 'price_syp' => 1000, 'price_aed' => 20, 'quantity' => 2],
        ]])->assertCreated();

        $this->api('PATCH', "/$id", ['cartons_count' => 2, 'carton_fee_aed' => 10])->assertOk();

        return [$id, $sara, $reem];
    }

    // ── الحسابات ─────────────────────────────────────

    public function test_new_basket_fixes_rate_and_fees_from_settings(): void
    {
        $id = $this->newBasket();

        $this->api('GET', "/$id")->assertOk()
            ->assertJsonPath('basket.is_open', true)
            ->assertJsonPath('basket.exchange_rate', 40)
            ->assertJsonPath('basket.product_fee_syp', 75)
            ->assertJsonPath('summary.pieces', 0);

        // تغيير سعر الصرف لاحقاً في الإعدادات لا يغيّر سعر السلة المفتوحة
        ExchangeRate::query()->update(['is_current' => false]);
        ExchangeRate::create(['from_currency' => 'AED', 'to_currency' => 'SYP', 'rate' => 99, 'product_fee_aed' => 75, 'accessory_fee_aed' => 50, 'is_current' => true]);
        $this->api('GET', "/$id")->assertJsonPath('basket.exchange_rate', 40);
    }

    public function test_all_numbers_are_calculated(): void
    {
        [$id, $sara, $reem] = $this->exampleBasket();

        // سعر الزبونة بالليرة كما أُدخل: سارة 2,500 + 600 = 3,100 · ريم 1,000 × 2 = 2,000 → 5,100
        // التكلفة: بضاعة 50+10+40 = 100 د + شحن 2×10 = 20 د = 120 د × 40 = 4,800 ل.س → ربح 300
        $res = $this->api('GET', "/$id")->assertOk()
            ->assertJsonPath('summary.customers', 2)
            ->assertJsonPath('summary.pieces', 4)
            ->assertJsonPath('summary.goods_aed', 100)
            ->assertJsonPath('summary.shipping_aed', 20)
            ->assertJsonPath('summary.shipping_share_aed', 5)
            ->assertJsonPath('summary.total_aed', 120)
            ->assertJsonPath('summary.cost_syp', 4800)
            ->assertJsonPath('summary.due_syp', 5100)
            ->assertJsonPath('summary.cost_complete', true)
            ->assertJsonPath('summary.margin_syp', 300)
            ->assertJsonPath('summary.balance_syp', 5100)
            ->assertJsonPath('summary.customers_without_deposit', 2);

        $byName = collect($res->json('customers'))->keyBy('customer.name');
        $this->assertSame(3100, $byName['سارة']['due_syp']);
        $this->assertSame(2000, $byName['ريم']['due_syp']);

        // الأرقام مكتوبة في الطلب أيضاً (تراها الرئيسية وتطبيق الزبونة)
        $this->assertEquals(3100, PurchaseRequest::where('customer_id', $sara->id)->value('final_price_syp'));
    }

    public function test_cartons_change_cost_not_customer_prices(): void
    {
        [$id] = $this->exampleBasket();

        // السعر المتفق عليه بالليرة لا يتغير؛ الشحن يرفع التكلفة فقط وينقص الربح
        $this->api('PATCH', "/$id", ['cartons_count' => 4])->assertOk()
            ->assertJsonPath('summary.shipping_aed', 40)
            ->assertJsonPath('summary.shipping_share_aed', 10)
            ->assertJsonPath('summary.due_syp', 5100)
            ->assertJsonPath('summary.margin_syp', -500); // 5,100 − (140 × 40)
    }

    public function test_customer_total_overrides_item_prices_and_can_be_edited(): void
    {
        $id = $this->newBasket();
        $c = $this->user('customer', 'وعد');
        $res = $this->withToken($this->token)->post("/api/v1/admin/baskets/$id/customers", [
            'customer_id' => $c->id, 'agreed_total_syp' => 122000, 'pickup_location' => 'انخل',
            'items' => [['image' => UploadedFile::fake()->image('a.jpg')], ['image' => UploadedFile::fake()->image('b.jpg')]],
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('summary.due_syp', 122000)
            ->assertJsonPath('summary.unpriced_items', 0)
            ->assertJsonPath('customers.0.pickup_location', 'انخل');

        $pr = $res->json('customers.0.id');
        $this->api('PATCH', "/$id/customers/$pr", ['agreed_total_syp' => 130000])->assertOk()->assertJsonPath('summary.due_syp', 130000);
        // بلا مبلغ كلي: القطع بلا سعر تُعدّ
        $this->api('PATCH', "/$id/customers/$pr", ['agreed_total_syp' => null])->assertOk()
            ->assertJsonPath('summary.due_syp', 0)
            ->assertJsonPath('summary.unpriced_items', 2);
    }

    public function test_profit_hidden_until_every_cost_is_known(): void
    {
        $id = $this->newBasket();
        $c = $this->user('customer', 'رنا');
        $this->api('POST', "/$id/customers", ['customer_id' => $c->id, 'items' => [
            ['price_syp' => 3000, 'price_aed' => 50],
            ['price_syp' => 1500],   // بلا تكلفة بالدرهم
        ]])->assertCreated()
            ->assertJsonPath('summary.due_syp', 4500)
            ->assertJsonPath('summary.cost_complete', false)
            ->assertJsonPath('summary.margin_syp', null);
    }

    public function test_carton_suggestion_is_shown_but_not_applied(): void
    {
        $id = $this->newBasket();
        $c = $this->user('customer', 'هبة');
        $this->api('POST', "/$id/customers", ['customer_id' => $c->id, 'items' => [['price_syp' => 300, 'price_aed' => 5, 'quantity' => 180]]]);

        $this->api('GET', "/$id")
            ->assertJsonPath('summary.suggested_cartons', ['min' => 2, 'max' => 3])
            ->assertJsonPath('summary.cartons_count', null)
            ->assertJsonPath('summary.shipping_aed', 0);
    }

    // ── الزبائن والقطع ────────────────────────────────

    public function test_adding_same_customer_twice_appends_to_her_order(): void
    {
        [$id, $sara] = $this->exampleBasket();

        $this->api('POST', "/$id/customers", ['customer_id' => $sara->id, 'items' => [['price_syp' => 1500]]])->assertCreated()
            ->assertJsonPath('summary.customers', 2)
            ->assertJsonPath('summary.pieces', 5);
    }

    public function test_quick_customer_by_name_and_phone_with_photo(): void
    {
        $id = $this->newBasket();

        $res = $this->withToken($this->token)->post("/api/v1/admin/baskets/$id/customers", [
            'name' => 'لمى',
            'phone' => '0944-123-456',
            'items' => [['price_syp' => 1200, 'size' => 'M', 'image' => UploadedFile::fake()->image('dress.jpg')]],
        ], ['Accept' => 'application/json'])->assertCreated();

        $customer = User::where('phone', '0944123456')->firstOrFail();
        $this->assertSame('customer', $customer->role->name);
        $this->assertStringEndsWith('@guest.wasla.invalid', $customer->email);

        $item = PurchaseRequestItem::firstOrFail();
        Storage::disk('public')->assertExists($item->image_path);
        $this->assertNotNull($res->json('customers.0.items.0.image_url'));

        // نفس الهاتف مرة ثانية ← نفس الزبونة
        $this->withToken($this->token)->postJson("/api/v1/admin/baskets/$id/customers", ['name' => 'لمى', 'phone' => '0944123456', 'items' => [['price_syp' => 100]]]);
        $this->assertSame(1, User::where('phone', '0944123456')->count());
    }

    public function test_basket_requires_exchange_rate_and_uses_it(): void
    {
        $this->api('POST', '', ['title' => 'بلا سعر'])->assertStatus(422)->assertJsonValidationErrors('exchange_rate');

        $id = $this->api('POST', '', ['exchange_rate' => 41.5])->assertCreated()->assertJsonPath('basket.exchange_rate', 41.5)->json('basket.id');

        // تعديل السعر قبل التسكير
        $this->api('PATCH', "/$id", ['exchange_rate' => 40])->assertOk()->assertJsonPath('basket.exchange_rate', 40);
        $this->api('PATCH', "/$id", ['exchange_rate' => ''])->assertStatus(422);
        $this->api('GET', '')->assertOk()->assertJsonStructure(['data', 'current_exchange_rate']);
    }

    public function test_customer_currency_prices_convert_to_syp_at_basket_rate(): void
    {
        $id = $this->api('POST', '', ['exchange_rate' => 38])->assertCreated()->json('basket.id'); // الدرهم = 38 ل.س، الدولار = 38 × 3.6725 = 139.555

        // دولار: السعر 10$ ← 1396 ل.س (مقرّب)، والمبلغ الكلي 100$ ← 13956
        $res = $this->withToken($this->token)->postJson("/api/v1/admin/baskets/$id/customers", [
            'name' => 'دانة', 'currency' => 'USD',
            'items' => [['price_syp' => 10]],
        ])->assertCreated()->assertJsonPath('customers.0.currency', 'USD')->assertJsonPath('customers.0.items.0.price_syp', 1396);
        $this->assertSame(1396, $res->json('customers.0.due_syp'));
        $this->assertEquals(10.0, $res->json('customers.0.in_currency.due'));

        // نفس الزبونة ثانية بعملة مختلفة ← تحتفظ بعملتها الأولى (دولار)
        $cust = User::where('name', 'دانة')->firstOrFail();
        $this->withToken($this->token)->postJson("/api/v1/admin/baskets/$id/customers", [
            'customer_id' => $cust->id, 'currency' => 'AED', 'items' => [['price_syp' => 10]],
        ])->assertCreated()->assertJsonPath('customers.0.currency', 'USD')->assertJsonPath('customers.0.due_syp', 2792);

        // دفعة 5$ ← 698 ل.س (5 × 139.555 = 697.775)
        $prId = PurchaseRequest::firstOrFail()->id;
        $this->api('POST', "/$id/customers/$prId/payments", ['amount_syp' => 5, 'method' => 'cash'])
            ->assertCreated()->assertJsonPath('customers.0.paid_syp', 698);

        // درهم: 20 د.إ ← 760 ل.س
        $this->withToken($this->token)->postJson("/api/v1/admin/baskets/$id/customers", [
            'name' => 'هبة', 'currency' => 'AED', 'items' => [['price_syp' => 20]],
        ])->assertCreated();
        $hiba = collect($this->api('GET', "/$id")->json('customers'))->firstWhere('customer.name', 'هبة');
        $this->assertSame(760, $hiba['due_syp']);
        $this->assertSame('AED', $hiba['currency']);

        // الافتراضي ليرة بدون تحويل
        $this->withToken($this->token)->postJson("/api/v1/admin/baskets/$id/customers", ['name' => 'سلمى', 'items' => [['price_syp' => 500]]])->assertCreated();
        $salma = collect($this->api('GET', "/$id")->json('customers'))->firstWhere('customer.name', 'سلمى');
        $this->assertSame('SYP', $salma['currency']);
        $this->assertSame(500, $salma['due_syp']);
        $this->assertNull($salma['in_currency']);
    }

    public function test_basket_customer_info_and_currency_can_be_edited(): void
    {
        $id = $this->api('POST', '', ['exchange_rate' => 38])->assertCreated()->json('basket.id');
        $this->withToken($this->token)->postJson("/api/v1/admin/baskets/$id/customers", ['name' => 'راما', 'phone' => '0911111111', 'items' => [['price_syp' => 1000]]])->assertCreated();
        User::factory()->create(['phone' => '0922222222']);
        $pr = PurchaseRequest::firstOrFail();

        $res = $this->api('PATCH', "/$id/customers/{$pr->id}", ['name' => 'راما غوجان', 'phone' => '0933-333-333', 'currency' => 'AED'])->assertOk();
        $res->assertJsonPath('customers.0.customer.name', 'راما غوجان')->assertJsonPath('customers.0.customer.phone', '0933333333')->assertJsonPath('customers.0.currency', 'AED');
        // سعر القطعة بالدرهم: 1000 ل.س ÷ 38
        $this->assertEquals(26.32, $res->json('customers.0.items.0.price_in_currency'));

        // رقم زبونة ثانية مرفوض
        $this->api('PATCH', "/$id/customers/{$pr->id}", ['phone' => '0922222222'])->assertStatus(422);
        // تعديل سعر القطعة بعملة الزبونة (الدرهم): 30 د.إ ← 1140 ل.س
        $itemId = $res->json('customers.0.items.0.id');
        $this->api('POST', "/$id/items/$itemId", ['price_syp' => 30])->assertOk()->assertJsonPath('customers.0.items.0.price_syp', 1140);
    }

    public function test_quick_customer_without_phone_is_allowed(): void
    {
        $id = $this->newBasket();

        $this->withToken($this->token)->postJson("/api/v1/admin/baskets/$id/customers", [
            'name' => 'رنا',
            'items' => [['price_syp' => 500]],
        ])->assertCreated()->assertJsonPath('customers.0.customer.name', 'رنا')->assertJsonPath('customers.0.customer.phone', null);

        $this->assertNull(User::where('name', 'رنا')->firstOrFail()->phone);
    }

    public function test_item_validation_messages_are_arabic(): void
    {
        $id = $this->newBasket();
        $c = $this->user('customer', 'نور');

        // قطعة بلا صورة ولا سعر مرفوضة — يكفي واحد منهما
        $this->api('POST', "/$id/customers", ['customer_id' => $c->id, 'items' => [['quantity' => 1]]])
            ->assertStatus(422)
            ->assertJsonPath('errors', fn ($e) => str_contains(json_encode($e, JSON_UNESCAPED_UNICODE), 'صورة أو سعر'));
    }

    public function test_edit_and_remove_item(): void
    {
        [$id] = $this->exampleBasket();
        $item = PurchaseRequestItem::where('product_name', 'بلوزة')->firstOrFail();

        $this->api('POST', "/$id/items/{$item->id}", ['quantity' => 1])->assertOk()->assertJsonPath('summary.pieces', 3);
        $this->api('DELETE', "/$id/items/{$item->id}")->assertOk()->assertJsonPath('summary.pieces', 2);
    }

    public function test_customer_with_payment_cannot_be_removed(): void
    {
        [$id, $sara] = $this->exampleBasket();
        $pr = PurchaseRequest::where('customer_id', $sara->id)->firstOrFail();

        $this->api('POST', "/$id/customers/{$pr->id}/payments", ['amount_syp' => 1000, 'method' => 'cash'])->assertCreated();
        $this->api('DELETE', "/$id/customers/{$pr->id}")->assertStatus(422);
        $this->assertNotNull($pr->fresh());
    }

    public function test_customer_without_payment_can_be_removed(): void
    {
        [$id, , $reem] = $this->exampleBasket();
        $pr = PurchaseRequest::where('customer_id', $reem->id)->firstOrFail();

        $this->api('DELETE', "/$id/customers/{$pr->id}")->assertOk()->assertJsonPath('summary.customers', 1);
    }

    public function test_customer_from_another_basket_is_rejected(): void
    {
        [$id, $sara] = $this->exampleBasket();
        $other = $this->newBasket();
        $pr = PurchaseRequest::where('customer_id', $sara->id)->firstOrFail();

        $this->api('POST', "/$other/customers/{$pr->id}/payments", ['amount_syp' => 100, 'method' => 'cash'])->assertNotFound();
    }

    // ── الدفعات ──────────────────────────────────────

    public function test_payments_reduce_balance(): void
    {
        [$id, $sara, $reem] = $this->exampleBasket();
        $saraPr = PurchaseRequest::where('customer_id', $sara->id)->firstOrFail();
        $reemPr = PurchaseRequest::where('customer_id', $reem->id)->firstOrFail();

        $this->api('POST', "/$id/customers/{$saraPr->id}/payments", ['amount_syp' => 1000, 'method' => 'sham_cash'])->assertCreated();
        $this->api('POST', "/$id/customers/{$reemPr->id}/payments", ['amount_syp' => 2000, 'method' => 'cash'])->assertCreated()
            ->assertJsonPath('summary.paid_syp', 3000)
            ->assertJsonPath('summary.balance_syp', 2100)   // سارة 3,100−1,000، وريم سدّدت ← 0
            ->assertJsonPath('summary.customers_without_deposit', 0);
    }

    public function test_double_tap_does_not_record_the_same_payment_twice(): void
    {
        [$id, $sara] = $this->exampleBasket();
        $pr = PurchaseRequest::where('customer_id', $sara->id)->firstOrFail();

        $this->api('POST', "/$id/customers/{$pr->id}/payments", ['amount_syp' => 1000, 'method' => 'sham_cash'])->assertCreated();
        $this->api('POST', "/$id/customers/{$pr->id}/payments", ['amount_syp' => 1000, 'method' => 'sham_cash'])
            ->assertStatus(422)->assertJsonValidationErrors('amount_syp');

        $this->assertSame(1, $pr->payments()->count());
    }

    public function test_payment_cannot_exceed_balance(): void
    {
        [$id, $sara] = $this->exampleBasket();
        $pr = PurchaseRequest::where('customer_id', $sara->id)->firstOrFail();

        $this->api('POST', "/$id/customers/{$pr->id}/payments", ['amount_syp' => 3101, 'method' => 'cash'])
            ->assertStatus(422)->assertJsonPath('errors.amount_syp.0', fn ($m) => str_contains($m, '3,100'));
        $this->api('POST', "/$id/customers/{$pr->id}/payments", ['amount_syp' => 3100, 'method' => 'cash'])->assertCreated();
        $this->api('POST', "/$id/customers/{$pr->id}/payments", ['amount_syp' => 50, 'method' => 'cash'])
            ->assertStatus(422)->assertJsonPath('errors.amount_syp.0', fn ($m) => str_contains($m, 'مسدّدة'));
    }

    public function test_payment_method_must_be_cash_or_sham_cash(): void
    {
        [$id, $sara] = $this->exampleBasket();
        $pr = PurchaseRequest::where('customer_id', $sara->id)->firstOrFail();

        $this->api('POST', "/$id/customers/{$pr->id}/payments", ['amount_syp' => 500, 'method' => 'alharam'])->assertStatus(422);
    }

    // ── التسكير ───────────────────────────────────────

    public function test_empty_basket_cannot_be_closed(): void
    {
        $id = $this->newBasket();

        $this->api('POST', "/$id/close")->assertStatus(422)->assertJsonPath('errors.basket.0', fn ($m) => str_contains($m, 'فارغة'));
    }

    public function test_basket_without_cartons_cannot_be_closed(): void
    {
        $id = $this->newBasket();
        $c = $this->user('customer', 'دانة');
        $this->api('POST', "/$id/customers", ['customer_id' => $c->id, 'items' => [['price_syp' => 500]]]);

        $this->api('POST', "/$id/close")->assertStatus(422)->assertJsonValidationErrors('cartons_count');
    }

    public function test_closing_locks_basket_notifies_customers_and_opens_next(): void
    {
        [$id, $sara, $reem] = $this->exampleBasket();

        $res = $this->api('POST', "/$id/close")->assertOk()
            ->assertJsonPath('basket.is_open', false)
            ->assertJsonPath('basket.stage', 'ordered')
            ->assertJsonPath('events.0.notified', 2);

        $this->assertNotNull($res->json('basket.eta_from'));

        // سلة جديدة فُتحت تلقائياً
        $next = ProcurementBatch::findOrFail($res->json('next_basket_id'));
        $this->assertTrue($next->isOpen());

        // كل زبونة وصلها إشعار فيه الباقي
        $this->assertSame(1, $sara->notifications()->count());
        $body = $sara->notifications()->first()->data['body'];
        $this->assertStringContainsString('3,100', $body);
        $this->assertMatchesRegularExpression('/\d+–\d+ (كانون|شباط|آذار|نيسان|أيار|حزيران|تموز|آب|أيلول|تشرين)/u', $body);
        $this->assertSame(PurchaseRequest::STATUS_PURCHASED, PurchaseRequest::where('customer_id', $reem->id)->value('status'));

        // بعد التسكير: لا إضافة ولا تعديل كراتين
        $this->api('POST', "/$id/customers", ['customer_id' => $sara->id, 'items' => [['price_syp' => 100]]])->assertStatus(422);
        $this->api('PATCH', "/$id", ['cartons_count' => 9])->assertStatus(422);
        $this->api('POST', "/$id/close")->assertStatus(422);
    }

    public function test_payment_can_still_be_recorded_after_closing(): void
    {
        [$id, $sara] = $this->exampleBasket();
        $this->api('POST', "/$id/close")->assertOk();
        $pr = PurchaseRequest::where('customer_id', $sara->id)->firstOrFail();

        $this->api('POST', "/$id/customers/{$pr->id}/payments", ['amount_syp' => 3100, 'method' => 'cash'])->assertCreated();
        $this->assertSame(0, collect($this->api('GET', "/$id")->json('customers'))->firstWhere('id', $pr->id)['balance_syp']);
    }

    // ── المراحل والموعد ───────────────────────────────

    public function test_stage_update_moves_eta_and_notifies(): void
    {
        [$id, $sara] = $this->exampleBasket();
        $this->api('POST', "/$id/close")->assertOk();
        $etaAtOrder = $this->api('GET', "/$id")->json('basket.eta_from');

        $res = $this->api('POST', "/$id/stages", ['stage' => 'arrived_syria'])->assertOk()
            ->assertJsonPath('basket.stage', 'arrived_syria')
            ->assertJsonPath('basket.stage_label', 'وصلت سوريا');

        // وصلت سوريا اليوم ← الباقي: 1 + 2 + 2 = 5 أيام
        $this->assertSame(today()->addDays(5)->toDateString(), $res->json('basket.eta_from'));
        $this->assertNotSame($etaAtOrder, $res->json('basket.eta_from'));
        $this->assertSame(2, $sara->notifications()->count());
    }

    public function test_stage_cannot_be_set_on_open_basket(): void
    {
        $id = $this->newBasket();

        $this->api('POST', "/$id/stages", ['stage' => 'left_uae'])->assertStatus(422);
    }

    public function test_manual_eta_requires_reason_and_notifies(): void
    {
        [$id, $sara] = $this->exampleBasket();
        $this->api('POST', "/$id/close")->assertOk();

        $this->api('POST', "/$id/eta", ['eta_from' => today()->addDays(20)->toDateString(), 'eta_to' => today()->addDays(22)->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors('note');

        $this->api('POST', "/$id/eta", ['eta_from' => today()->addDays(20)->toDateString(), 'eta_to' => today()->addDays(22)->toDateString(), 'note' => 'تأخير الجمارك'])
            ->assertOk()->assertJsonPath('basket.eta_note', 'تأخير الجمارك');

        $bodies = $sara->notifications()->get()->pluck('data.body')->implode(' | ');
        $this->assertStringContainsString('تأخير الجمارك', $bodies);
        $this->assertStringContainsString('كانون', $bodies, 'التاريخ بأسماء الأشهر الشامية');
        $this->assertStringNotContainsString('December', $bodies);
    }

    // ── البحث والصلاحيات ──────────────────────────────

    public function test_customer_search_by_name_or_phone(): void
    {
        $this->user('customer', 'سارة محمد', '0933111222');
        $this->user('staff', 'سارة الموظفة');

        $this->api('GET', '/customers/search?q=سارة')->assertOk()->assertJsonCount(1, 'data');
        $this->api('GET', '/customers/search?q=111222')->assertOk()->assertJsonPath('data.0.name', 'سارة محمد');
    }

    public function test_list_shows_open_baskets_with_totals(): void
    {
        [$id] = $this->exampleBasket();

        $this->api('GET', '?status=open')->assertOk()
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.summary.due_syp', 5100);
    }

    public function test_accountant_cannot_manage_baskets(): void
    {
        $acc = $this->user('accountant', 'محاسبة');
        $token = $acc->createToken(config('panel.token_name'), [config('panel.token_ability')], now()->addHour())->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/admin/baskets')->assertStatus(403);
    }
}
