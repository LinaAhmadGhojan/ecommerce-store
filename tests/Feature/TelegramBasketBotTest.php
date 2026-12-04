<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ExchangeRate;
use App\Models\ProcurementBatch;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\Role;
use App\Models\User;
use App\Services\Telegram\BasketBot;
use App\Services\Telegram\ItemCaption;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** بوت السلال: الربط، المحادثة، الصور والأسعار بالليرة، الحفظ في السلة، النشر في قناة الفريق. */
class TelegramBasketBotTest extends TestCase
{
    use RefreshDatabase;

    private const STAFF_TG = 5550001;

    private array $sent = [];

    private string $memberStatus = 'administrator';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('public');
        ExchangeRate::create(['from_currency' => 'AED', 'to_currency' => 'SYP', 'rate' => 38, 'product_fee_aed' => 75, 'accessory_fee_aed' => 50, 'is_current' => true]);
        config(['telegram.bot_token' => 'TEST-TOKEN', 'telegram.team_chat_id' => '-1001']);

        Http::fake([
            'api.telegram.org/botTEST-TOKEN/getFile*' => Http::response(['ok' => true, 'result' => ['file_path' => 'photos/p1.jpg']]),
            'api.telegram.org/file/botTEST-TOKEN/*' => Http::response('JPEGBYTES'),
            'api.telegram.org/botTEST-TOKEN/getMe' => Http::response(['ok' => true, 'result' => ['id' => 777, 'username' => 'wasla_test_bot']]),
            'api.telegram.org/botTEST-TOKEN/getChatMember' => fn () => Http::response(['ok' => true, 'result' => ['status' => $this->memberStatus]]),
            'api.telegram.org/*' => function (Request $r) {
                $this->sent[] = ['url' => $r->url(), 'data' => $r->data()];

                return Http::response(['ok' => true, 'result' => []]);
            },
        ]);
    }

    private function staff(string $role = 'staff'): User
    {
        return User::create([
            'name' => 'موظفة السلال', 'email' => uniqid().'@wasla.test', 'password' => Hash::make('x'),
            'role_id' => Role::where('name', $role)->value('id'), 'is_active' => true, 'telegram_user_id' => self::STAFF_TG,
        ]);
    }

    private function say(string $text, int $from = self::STAFF_TG): void
    {
        app(BasketBot::class)->handle(['update_id' => 1, 'message' => ['chat' => ['id' => $from, 'type' => 'private'], 'from' => ['id' => $from], 'text' => $text]]);
    }

    private function photo(string $caption, ?string $group = null): void
    {
        app(BasketBot::class)->handle(['update_id' => 2, 'message' => array_filter([
            'chat' => ['id' => self::STAFF_TG, 'type' => 'private'], 'from' => ['id' => self::STAFF_TG],
            'photo' => [['file_id' => 'small', 'width' => 90, 'height' => 90], ['file_id' => 'big', 'width' => 1280, 'height' => 960]],
            'caption' => $caption,
            'media_group_id' => $group,
        ], fn ($v) => $v !== null && $v !== '')]);
    }

    private function forwarded(int $channelId, string $title, string $caption = ''): void
    {
        app(BasketBot::class)->handle(['update_id' => 3, 'message' => array_filter([
            'chat' => ['id' => self::STAFF_TG, 'type' => 'private'], 'from' => ['id' => self::STAFF_TG],
            'forward_origin' => ['type' => 'channel', 'chat' => ['id' => $channelId, 'title' => $title, 'type' => 'channel']],
            'photo' => [['file_id' => 'big', 'width' => 1280, 'height' => 960]],
            'caption' => $caption,
        ], fn ($v) => $v !== '')]);
    }

    private function customer(string $name, ?string $phone = null): User
    {
        return User::create(['name' => $name, 'email' => uniqid('c').'@x.test', 'phone' => $phone, 'password' => Hash::make('x'), 'role_id' => Role::where('name', 'customer')->value('id'), 'is_active' => true]);
    }

    private function lastText(): string
    {
        $msgs = array_values(array_filter($this->sent, fn ($s) => str_contains($s['url'], 'sendMessage')));

        return end($msgs)['data']['text'] ?? '';
    }

    // ── التعليق ───────────────────────────────────────

    public function test_caption_parser_understands_syp_size_qty_and_cost(): void
    {
        $this->assertSame(8000, ItemCaption::parse('8000')['price_syp']);
        $this->assertSame(8000, ItemCaption::parse('8,000 M')['price_syp']);
        $this->assertSame('M', ItemCaption::parse('8,000 M')['size']);
        $p = ItemCaption::parse('١٢٠٠٠ 38 ×2 فستان أسود د50');
        $this->assertSame(12000, $p['price_syp']);
        $this->assertSame('38', $p['size']);
        $this->assertSame(2, $p['quantity']);
        $this->assertSame(50.0, $p['price_aed']);
        $this->assertSame('فستان أسود', $p['product_name']);
        $this->assertNull(ItemCaption::parse('فستان حلو'));
    }

    // ── الربط والصلاحية ──────────────────────────────

    public function test_unknown_user_gets_their_id_and_nothing_else(): void
    {
        $this->say('مرحبا', 999);

        $this->assertStringContainsString('999', $this->lastText());
        $this->assertSame(0, ProcurementBatch::count());
    }

    public function test_accountant_without_basket_permission_is_refused(): void
    {
        $this->staff('accountant');
        $this->say(BasketBot::BTN_NEW);

        $this->assertStringContainsString('صلاحية السلال', $this->lastText());
    }

    public function test_group_messages_are_ignored(): void
    {
        $this->staff();
        app(BasketBot::class)->handle(['message' => ['chat' => ['id' => -100, 'type' => 'supergroup'], 'from' => ['id' => self::STAFF_TG], 'text' => BasketBot::BTN_NEW]]);

        $this->assertSame([], $this->sent);
    }

    // ── المحادثة الكاملة ─────────────────────────────

    public function test_guided_flow_photos_without_prices_then_total(): void
    {
        $this->staff();

        $this->say(BasketBot::BTN_NEW);
        $this->say('لمى');
        $this->say('0944-111-222');
        $this->photo('');                 // صورة بلا سعر — مقبولة
        $this->photo('8000 M');           // السعر تحت الصورة اختياري
        $this->say(BasketBot::BTN_DONE);
        $this->assertStringContainsString('المجموع الكلي', $this->lastText());
        $this->say('20 الف');

        $this->assertStringContainsString('لمى', $this->lastText());
        $this->assertStringContainsString('20,000', $this->lastText());

        $basket = ProcurementBatch::firstOrFail();
        $this->assertTrue($basket->isOpen());
        $this->assertSame('لمى', User::where('phone', '0944111222')->value('name'));
        $this->assertCount(2, PurchaseRequestItem::all());
        Storage::disk('public')->assertExists(PurchaseRequestItem::first()->image_path);
        $this->assertEquals(20000, PurchaseRequest::first()->agreed_total_syp); // المجموع الكلي يشمل كل الصور

        $this->assertNotEmpty(array_filter($this->sent, fn ($s) => str_contains($s['url'], 'sendMediaGroup')));
        $this->assertSame(1, AuditLog::where('action', 'telegram.baskets.customers.add')->count());
    }

    // ── المنشور الجاهز (كما في القناة) ────────────────

    public function test_channel_style_post_exactly_as_the_team_writes_it(): void
    {
        $this->staff();
        $this->photo("الاسم وعد المطلق\nالسعر ١٢٢ الف\nالرعبون\nالباقي\nمكان الاستلام انخل");

        $pr = PurchaseRequest::with('customer', 'items')->firstOrFail();
        $this->assertSame('وعد المطلق', $pr->customer->name);
        $this->assertEquals(122000, $pr->agreed_total_syp);
        $this->assertSame('انخل', $pr->pickup_location);
        $this->assertCount(1, $pr->items);
        $this->assertEquals(122000, $pr->final_price_syp);              // المطلوب = السعر الكلي
        $this->assertStringContainsString('122,000', $this->lastText());
        $this->assertStringContainsString('انخل', $this->lastText());
    }

    public function test_post_with_deposit_records_a_payment_and_balance(): void
    {
        $this->staff();
        $this->photo("الاسم: سارة\nالهاتف 0933-222-333\nالسعر 100 الف\nالعربون 40 الف شام كاش");

        $pr = PurchaseRequest::firstOrFail();
        $payment = $pr->payments()->firstOrFail();
        $this->assertEquals(40000, $payment->amount_syp);
        $this->assertSame('sham_cash', $payment->method);
        $this->assertStringContainsString('60,000', $this->lastText());   // الباقي
    }

    public function test_album_photos_all_go_to_the_same_customer(): void
    {
        $this->staff();
        $this->photo('', 'album-1');                                       // وصلت قبل النص
        $this->photo("الاسم هبة\nالسعر 90 الف", 'album-1');               // الصورة التي تحمل النص
        $this->photo('', 'album-1');                                       // بعده

        $this->assertSame(1, PurchaseRequest::count());
        $this->assertSame(3, PurchaseRequestItem::count());
        $this->assertEquals(90000, PurchaseRequest::first()->final_price_syp);
    }

    public function test_second_post_for_same_name_in_same_basket_adds_to_her_total(): void
    {
        $this->staff();
        $this->photo("الاسم وعد\nالسعر 50 الف");
        $this->photo("الاسم وعد\nالسعر 30 الف");

        $this->assertSame(1, User::where('name', 'وعد')->count());
        $this->assertEquals(80000, PurchaseRequest::first()->agreed_total_syp);
    }

    public function test_post_without_price_is_saved_and_flagged(): void
    {
        $this->staff();
        $this->photo("الاسم رنا\nمكان الاستلام دمشق");

        $this->assertSame(1, PurchaseRequestItem::count());
        $this->assertStringContainsString('ما في سعر', $this->lastText());
    }

    public function test_existing_customer_by_phone_and_existing_open_basket(): void
    {
        $staff = $this->staff();
        $open = app(\App\Services\Baskets\BasketService::class)->create(['title' => 'سلة كانون'], $staff);
        User::create(['name' => 'سارة', 'email' => 's@x.test', 'phone' => '0933000111', 'password' => Hash::make('x'), 'role_id' => Role::where('name', 'customer')->value('id'), 'is_active' => true]);

        $this->say(BasketBot::BTN_NEW);
        $this->say('0933000111');                // رقم موجود ← الزبونة نفسها مباشرة
        $this->assertStringContainsString('سارة', $this->lastText());
        $this->photo('9000');
        $this->say(BasketBot::BTN_DONE);

        $this->assertSame(1, ProcurementBatch::count());
        $this->assertSame($open->id, PurchaseRequestItem::first()->purchaseRequest->procurement_batch_id);
        $this->assertSame(1, User::where('phone', '0933000111')->count());
    }

    public function test_cancel_discards_downloaded_photos(): void
    {
        $this->staff();
        $this->say(BasketBot::BTN_NEW);
        $this->say('رنا');
        $this->say('0944000999');
        $this->photo('7000');
        $this->assertNotEmpty(Storage::disk('public')->allFiles('baskets/telegram'));

        $this->say(BasketBot::BTN_CANCEL);

        $this->assertSame([], Storage::disk('public')->allFiles('baskets/telegram'));
        $this->assertSame(0, PurchaseRequestItem::count());
    }

    public function test_basket_summary_button(): void
    {
        $this->staff();
        $this->say(BasketBot::BTN_BASKET);
        $this->assertStringContainsString('ما في سلة مفتوحة', $this->lastText());
    }

    // ── webhook ───────────────────────────────────────

    public function test_webhook_requires_the_secret_header(): void
    {
        config(['telegram.webhook_secret' => 'long-random-secret']);

        $this->postJson('/api/telegram/webhook', ['message' => []])->assertStatus(403);
        $this->postJson('/api/telegram/webhook', ['message' => []], ['X-Telegram-Bot-Api-Secret-Token' => 'wrong'])->assertStatus(403);
        $this->postJson('/api/telegram/webhook', ['update_id' => 1], ['X-Telegram-Bot-Api-Secret-Token' => 'long-random-secret'])->assertOk();
    }

    public function test_link_telegram_id_from_staff_screen(): void
    {
        $admin = User::create(['name' => 'المديرة', 'email' => 'a@x.test', 'password' => Hash::make('x'), 'role_id' => Role::where('name', 'admin')->value('id'), 'is_active' => true]);
        $staff = User::create(['name' => 'ريم', 'email' => 'r@x.test', 'password' => Hash::make('x'), 'role_id' => Role::where('name', 'staff')->value('id'), 'is_active' => true]);
        $token = $admin->createToken(config('panel.token_name'), [config('panel.token_ability')], now()->addHour())->plainTextToken;

        $this->withToken($token)->patchJson("/api/v1/admin/staff/{$staff->id}", ['telegram_user_id' => 123456789])->assertOk()
            ->assertJsonPath('user.telegram_user_id', 123456789);
    }

    // ── البحث بالاسم ──────────────────────────────────

    public function test_post_finds_existing_customer_by_name_ignoring_spelling(): void
    {
        $this->staff();
        $old = $this->customer('أسماء  المطلق', '0933000777');

        $this->photo("الاسم اسماء المطلق\nالسعر 40 الف");

        $this->assertSame(1, User::whereHas('role', fn ($r) => $r->where('name', 'customer'))->count());
        $this->assertSame($old->id, PurchaseRequest::first()->customer_id);
    }

    public function test_two_customers_with_same_name_asks_which_one(): void
    {
        $this->staff();
        $a = $this->customer('سارة', '0933111111');
        $this->customer('سارة', '0944222222');

        $this->photo("الاسم سارة\nالسعر 70 الف");
        $this->assertStringContainsString('أكثر من زبونة', $this->lastText());
        $this->assertSame(0, PurchaseRequest::count());

        $this->say("سارة · 0933111111 #{$a->id}");

        $this->assertSame($a->id, PurchaseRequest::first()->customer_id);
        $this->assertEquals(70000, PurchaseRequest::first()->agreed_total_syp);
    }

    public function test_choosing_new_customer_creates_one(): void
    {
        $this->staff();
        $this->customer('سارة', '0933111111');
        $this->customer('سارة', '0944222222');

        $this->photo("الاسم سارة\nالسعر 70 الف");
        $this->say(BasketBot::NEW_CUSTOMER_PREFIX.'سارة');

        $this->assertSame(3, User::where('name', 'سارة')->count());
    }

    public function test_guided_name_finds_existing_customer(): void
    {
        $this->staff();
        $this->customer('هبة', '0933555000');

        $this->say(BasketBot::BTN_NEW);
        $this->say('هبه');
        $this->assertStringContainsString('هبة', $this->lastText());
        $this->assertStringContainsString('صور القطع', $this->lastText());
    }

    // ── قناة الفرز ─────────────────────────────────────

    public function test_admin_links_sorting_channel_by_forwarding_a_post(): void
    {
        $this->staff('admin');
        $this->say(BasketBot::BTN_CHANNEL);
        $this->forwarded(-100555, 'طلبيات وصلة');

        $this->assertStringContainsString('انربطت قناة الفرز', $this->lastText());
        $this->assertSame(-100555, app(\App\Services\Admin\PanelSettings::class)->telegramChannel()['id']);
        $this->assertNotEmpty(array_filter($this->sent, fn ($s) => str_contains($s['url'], 'sendMessage') && ($s['data']['chat_id'] ?? null) === -100555));
    }

    public function test_channel_link_refused_when_bot_is_not_admin(): void
    {
        $this->memberStatus = 'member';
        config(['telegram.team_chat_id' => null]);
        $this->staff('admin');
        $this->say(BasketBot::BTN_CHANNEL);
        $this->forwarded(-100555, 'قناة');

        $this->assertStringContainsString('مو أدمن', $this->lastText());
        $this->assertNull(app(\App\Services\Admin\PanelSettings::class)->telegramChannel());
    }

    public function test_staff_cannot_link_channel(): void
    {
        config(['telegram.team_chat_id' => null]);
        $this->staff('staff');
        $this->say(BasketBot::BTN_CHANNEL);

        $this->assertStringContainsString('للمديرة فقط', $this->lastText());
    }

    public function test_post_forwarded_from_the_sorting_channel_is_not_reposted_there(): void
    {
        config(['telegram.team_chat_id' => '-100555']);
        $this->staff();
        $this->forwarded(-100555, 'طلبيات وصلة', "الاسم وعد\nالسعر 50 الف");

        $this->assertSame(1, PurchaseRequest::count());
        $this->assertSame([], array_filter($this->sent, fn ($s) => str_contains($s['url'], 'sendMediaGroup')));
    }

    // ── تسكير السلة من البوت ──────────────────────────

    public function test_close_basket_asks_shein_price_cartons_fee_and_eta(): void
    {
        $this->staff();
        $this->photo("الاسم لمى\nالسعر 100 الف");

        $this->say(BasketBot::BTN_CLOSE);
        $this->assertStringContainsString('سعر طلبية شي إن', $this->lastText());
        $this->say('1,250.50');
        $this->assertStringContainsString('كرتون', $this->lastText());
        $this->say('٢');
        $this->assertStringContainsString('سعر الكرتون', $this->lastText());
        $this->say('150');
        $this->assertStringContainsString('موعد وصول', $this->lastText());
        $this->say('18-20/12/2099');
        $text = $this->lastText();
        $this->assertStringContainsString('1,250.50 د.إ', $text);
        $this->assertStringContainsString('2 × 150 د.إ = 300 د.إ', $text);
        $this->assertStringContainsString('18–20 كانون الأول', $text);
        $this->assertTrue(ProcurementBatch::first()->isOpen());

        $this->say(BasketBot::BTN_CONFIRM_CLOSE);

        $closed = ProcurementBatch::orderBy('id')->first();
        $this->assertFalse($closed->isOpen());
        $this->assertSame(2, $closed->cartons_count);
        $this->assertEquals(150, $closed->carton_fee_aed);
        $this->assertEquals(1250.5, $closed->shein_total_aed);
        $this->assertSame('2099-12-18', $closed->eta_from->toDateString());
        $this->assertSame('2099-12-20', $closed->eta_to->toDateString());
        $this->assertSame(2, ProcurementBatch::count());                 // انفتحت سلة جديدة
        $this->assertStringContainsString('تسكّرت', $this->lastText());
        $this->assertSame(1, AuditLog::where('action', 'telegram.baskets.close')->count());
    }

    public function test_close_with_skip_and_auto_eta(): void
    {
        $this->staff();
        $this->photo("الاسم لمى\nالسعر 100 الف");

        $this->say(BasketBot::BTN_CLOSE);
        $this->say(BasketBot::BTN_SKIP);
        $this->say('1');
        $this->say('165');
        $this->say('⏱️ تلقائي: x');
        $this->assertStringContainsString('ما انكتبت', $this->lastText());
        $this->say(BasketBot::BTN_CONFIRM_CLOSE);

        $closed = ProcurementBatch::orderBy('id')->first();
        $this->assertFalse($closed->isOpen());
        $this->assertNull($closed->shein_total_aed);
        $this->assertNotNull($closed->eta_from);
    }

    public function test_eta_parser(): void
    {
        $this->assertNull(BasketBot::parseEta('بكرا'));
        $this->assertNull(BasketBot::parseEta('31/2'));
        [$f, $t] = BasketBot::parseEta('٢٠/١٢/2099');
        $this->assertSame('2099-12-20', $f->toDateString());
        $this->assertSame('2099-12-20', $t->toDateString());
    }

    public function test_close_with_empty_basket_says_so(): void
    {
        $staff = $this->staff();
        app(\App\Services\Baskets\BasketService::class)->create(['title' => 'فاضية'], $staff);

        $this->say(BasketBot::BTN_CLOSE);
        $this->assertStringContainsString('فاضية', $this->lastText());
    }

    // ── ملخص اليوم ────────────────────────────────────

    public function test_daily_summary_shows_numbers_by_permission(): void
    {
        $this->staff('admin');
        $this->photo("الاسم لمى\nالسعر 100 الف");

        $this->say(BasketBot::BTN_SUMMARY);
        $text = $this->lastText();
        $this->assertStringContainsString('لوحة وصلة', $text);
        $this->assertStringContainsString('على الزبائن', $text);   // المديرة ترى المال
        $this->assertStringContainsString('100,000', $text);
    }

    // ── صور كملفات + أزرار بترميز مختلف ──────────────

    private function document(string $caption = '', ?string $group = null): void
    {
        app(BasketBot::class)->handle(['update_id' => 4, 'message' => array_filter([
            'chat' => ['id' => self::STAFF_TG, 'type' => 'private'], 'from' => ['id' => self::STAFF_TG],
            'document' => ['file_id' => 'doc-'.uniqid(), 'file_name' => 'x.png', 'mime_type' => 'image/png'],
            'caption' => $caption,
            'media_group_id' => $group,
        ], fn ($v) => $v !== null && $v !== '')]);
    }

    public function test_images_sent_as_files_are_counted_in_guided_flow(): void
    {
        $this->staff();
        $this->say(BasketBot::BTN_NEW);
        $this->say('دانة');
        $this->say(BasketBot::BTN_SKIP);
        $this->photo('');
        $this->document();
        $this->document();
        $this->say("\u{2705}\u{FE0F} تم");          // ✅ بترميز تلغرام للكمبيوتر
        $this->assertStringContainsString('المجموع الكلي', $this->lastText());
        $this->say(BasketBot::BTN_SKIP);

        $this->assertSame(3, PurchaseRequestItem::count());
    }

    public function test_post_as_files_album_counts_all_images(): void
    {
        $this->staff();
        $this->document("الاسم ميس\nالسعر 60 الف", 'files-1');
        $this->document('', 'files-1');

        $this->assertSame(2, PurchaseRequestItem::count());
    }

    public function test_non_image_file_is_ignored(): void
    {
        $this->staff();
        $this->say(BasketBot::BTN_NEW);
        $this->say('رهف');
        $this->say(BasketBot::BTN_SKIP);
        app(BasketBot::class)->handle(['message' => [
            'chat' => ['id' => self::STAFF_TG, 'type' => 'private'], 'from' => ['id' => self::STAFF_TG],
            'document' => ['file_id' => 'pdf', 'file_name' => 'x.pdf', 'mime_type' => 'application/pdf'],
        ]]);

        $this->assertStringContainsString('صورة القطعة', $this->lastText());
    }

    // ── ملفات السلة ──────────────────────────────

    private function documentsSent(): array
    {
        return array_values(array_filter($this->sent, fn ($r) => str_ends_with($r['url'], '/sendDocument')));
    }

    public function test_sheet_and_labels_buttons_send_one_file_each(): void
    {
        $this->staff();
        $this->photo("الاسم وعد المطلق\nالسعر ١٢٢ الف\nمكان الاستلام انخل");
        $this->photo("الاسم سارة\nالسعر 90 الف");

        $before = glob(storage_path('app/exports/*.pdf'));
        $this->say(BasketBot::BTN_SHEET);
        $this->assertCount(1, $this->documentsSent());

        $this->say("\u{1F3F7} الليبلات");   // إيموجي بترميز مختلف
        $this->assertCount(2, $this->documentsSent());
        $this->assertSame($before, glob(storage_path('app/exports/*.pdf')));   // الملفات المؤقتة انمسحت
    }

    public function test_files_asks_which_basket_when_several(): void
    {
        $this->staff();
        $this->photo("الاسم هبة\nالسعر 50 الف");
        $old = ProcurementBatch::first();
        $old->update(['status' => ProcurementBatch::STATUS_CLOSED]);
        $svc = app(\App\Services\Baskets\BasketService::class);
        $svc->addCustomer($svc->create([], null), $this->customer('ريم'), [['price_syp' => 10000]]);

        $this->say(BasketBot::BTN_LABELS);
        $this->assertStringContainsString('أي سلة', $this->lastText());
        $this->assertCount(0, $this->documentsSent());

        $this->say('🏷️ ليبلات سلة #'.$old->id.' — x');
        $this->assertCount(1, $this->documentsSent());
    }

    // ── ألبوم: التأكيد بعد ما توصل كل الصور ─────────────

    public function test_album_confirmation_waits_for_all_photos(): void
    {
        $this->staff();
        $this->photo("الاسم اسراء هلال\nالسعر ٥٠٠ الف\nالرعبون ١٠٠\nالباقي ٤٠٠", 'alb-1');
        $this->photo('', 'alb-1');
        $this->photo('', 'alb-1');

        $confirms = fn () => count(array_filter($this->sent, fn ($r) => str_contains(json_encode($r['data'], JSON_UNESCAPED_UNICODE), 'انضافت')));
        $this->assertSame(0, $confirms());          // لسا عم توصل صور

        app(BasketBot::class)->flushAlbums(0);
        $this->assertSame(1, $confirms());
        $this->assertSame(3, PurchaseRequestItem::count());
        $all = json_encode($this->sent, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('الصور: 3', $all);
        $this->assertStringContainsString('المدفوع: 100,000', $all);   // «الرعبون ١٠٠» = 100 ألف

        app(BasketBot::class)->flushAlbums(0);
        $this->assertSame(1, $confirms());          // ما بيتكرر
    }

    public function test_label_command_sends_one_label(): void
    {
        $this->staff();
        $this->photo("الاسم وعد المطلق\nالسعر 30 الف");

        $this->say('ليبل وعد المطلق');
        $this->assertCount(1, $this->documentsSent());

        $this->say('ليبل حدا مو موجود');
        $this->assertStringContainsString('ما لقيت', $this->lastText());
    }

    // ── الأرشفة والصندوق ─────────────────────────────

    private function closedBasketWithProfit(): ProcurementBatch
    {
        $this->photo("الاسم لمى\nالسعر 500 الف\nالعربون 500 الف");
        $basket = ProcurementBatch::first();
        // تكلفة: (1000 + 1×165) د.إ × 38 = 44,270 ل.س
        app(\App\Services\Baskets\BasketService::class)->update($basket, ['shein_total_aed' => 1000, 'cartons_count' => 1, 'carton_fee_aed' => 165]);
        app(\App\Services\Baskets\BasketService::class)->close($basket->fresh(), User::first());

        return $basket->fresh();
    }

    public function test_archive_suggests_fund_share_and_admin_confirms(): void
    {
        $this->staff('admin');
        $basket = $this->closedBasketWithProfit();

        $this->say(BasketBot::BTN_ARCHIVE);
        $this->assertStringContainsString('الربح', $this->lastText());
        $this->assertStringContainsString('455,730', $this->lastText());   // 500,000 − 44,270
        $this->say(BasketBot::BTN_YES_ARCHIVE);

        $this->assertNotNull($basket->fresh()->archived_at);
        $this->assertSame(455730, $basket->fresh()->profit_syp);
        $this->assertStringContainsString('45,573', $this->lastText());    // 10%

        $this->say('✅ اي، ضيفي 45,573 ل.س');
        $this->assertSame(45573, app(\App\Services\Baskets\FundService::class)->balance());
        $this->assertSame(1, \App\Models\FundEntry::where('type', 'basket_share')->count());
    }

    public function test_archive_share_can_be_refused_or_changed(): void
    {
        $this->staff('admin');
        $this->closedBasketWithProfit();
        $this->say(BasketBot::BTN_ARCHIVE);
        $this->say(BasketBot::BTN_YES_ARCHIVE);
        $this->say('40 الف');

        $this->assertSame(40000, app(\App\Services\Baskets\FundService::class)->balance());
    }

    public function test_fund_add_withdraw_adjust(): void
    {
        $this->staff('admin');

        $this->say(BasketBot::BTN_FUND);
        $this->assertStringContainsString('الرصيد: <b>0 ل.س', $this->lastText());

        $this->say(BasketBot::BTN_FUND_ADD);
        $this->say('300 الف');
        $this->say(BasketBot::BTN_SKIP);
        $this->assertStringContainsString('300,000', $this->lastText());

        $this->say(BasketBot::BTN_FUND_WITHDRAW);
        $this->say('500 الف');
        $this->say('شراء أكياس');
        $this->assertStringContainsString('الرصيد ما بيكفي', $this->lastText());

        $this->say(BasketBot::BTN_FUND_WITHDRAW);
        $this->say('100 الف');
        $this->say('');
        $this->assertStringContainsString('سبب السحب', $this->lastText());
        $this->say('شراء أكياس');

        $this->say(BasketBot::BTN_FUND_ADJUST);
        $this->say('190 الف');
        $this->say('عدّينا الصندوق');

        $fund = app(\App\Services\Baskets\FundService::class);
        $this->assertSame(190000, $fund->balance());
        $this->assertSame([300000, -100000, -10000], \App\Models\FundEntry::orderBy('id')->pluck('amount_syp')->all());
        $this->assertSame(3, AuditLog::where('action', 'like', 'telegram.fund.%')->count());
    }

    public function test_fund_is_admin_only(): void
    {
        $this->staff();
        $this->say(BasketBot::BTN_FUND);
        $this->assertStringContainsString('للمديرة فقط', $this->lastText());
    }

    public function test_fund_entries_are_immutable(): void
    {
        $entry = app(\App\Services\Baskets\FundService::class)->deposit(1000, null, $this->staff('admin'));
        $this->expectException(\LogicException::class);
        $entry->delete();
    }

    // ── لوحة البوت ────────────────────────────────────

    public function test_dashboard_shows_shipping_owing_and_fund(): void
    {
        $this->staff('admin');
        $this->photo("الاسم لمى\nالسعر 500 الف\nالعربون 100 الف");
        $basket = ProcurementBatch::first();
        app(\App\Services\Baskets\BasketService::class)->update($basket, ['cartons_count' => 1]);
        app(\App\Services\Baskets\BasketService::class)->close($basket->fresh(), User::first());
        $this->photo("الاسم ريم\nالسعر 50 الف");

        $this->say(BasketBot::BTN_SUMMARY);
        $text = $this->lastText();
        $this->assertStringContainsString('بالشحن: <b>1</b>', $text);
        $this->assertStringContainsString('450,000', $text);          // الباقي على الزبائن 400 + 50
        $this->assertStringContainsString('الصندوق', $text);

        $this->say(BasketBot::BTN_OWING);
        $this->assertStringContainsString('1. <b>لمى</b> — 400,000', $this->lastText());

        $this->say(BasketBot::BTN_SHIPPING);
        $this->assertStringContainsString($basket->title, $this->lastText());
    }

    public function test_dashboard_hides_money_from_staff(): void
    {
        $this->staff();
        $this->photo("الاسم لمى\nالسعر 500 الف");

        $this->say(BasketBot::BTN_SUMMARY);
        $this->assertStringNotContainsString('على الزبائن', $this->lastText());
        $this->assertStringNotContainsString('الصندوق', $this->lastText());

        $this->say(BasketBot::BTN_OWING);
        $this->assertStringContainsString('للمديرة', $this->lastText());
    }

    // ── تحديث مراحل الشحن ─────────────────────────────

    private function closedBasket(): ProcurementBatch
    {
        $this->photo("الاسم لمى\nالسعر 100 الف");
        $basket = ProcurementBatch::first();
        app(\App\Services\Baskets\BasketService::class)->update($basket, ['cartons_count' => 1]);
        app(\App\Services\Baskets\BasketService::class)->close($basket->fresh(), User::first());

        return $basket->fresh();
    }

    public function test_stage_update_from_bot_notifies_and_posts_to_channel(): void
    {
        $this->staff();
        $basket = $this->closedBasket();
        $this->sent = [];

        $this->say(BasketBot::BTN_STAGE);
        $this->assertStringContainsString('المرحلة الحالية: <b>تم الطلب من شي إن</b>', $this->lastText());
        $this->assertStringContainsString('➡️ وصلت سوريا', json_encode($this->sent, JSON_UNESCAPED_UNICODE));

        $this->say('➡️ وصلت سوريا');
        $this->assertStringContainsString('ملاحظة', $this->lastText());
        $this->say('بوليصة 7781');

        $basket->refresh();
        $this->assertSame('arrived_syria', $basket->stage);
        $this->assertStringContainsString('انبعت إشعار لـ 1 زبونة', $this->lastText());
        $channel = collect($this->sent)->filter(fn ($r) => ($r['data']['chat_id'] ?? null) == '-1001')->pluck('data.text')->implode("\n");
        $this->assertStringContainsString('وصلت سوريا', $channel);
        $this->assertStringContainsString('بوليصة 7781', $channel);
        $this->assertSame(1, AuditLog::where('action', 'telegram.baskets.stages')->count());
    }

    public function test_eta_change_from_bot_requires_reason(): void
    {
        $this->staff();
        $basket = $this->closedBasket();

        $this->say(BasketBot::BTN_STAGE);
        $this->say(BasketBot::BTN_ETA);
        $this->say('25-27/12/2099');
        $this->say('ا');
        $this->assertStringContainsString('السبب', $this->lastText());
        $this->say('تأخير بالجمارك');

        $basket->refresh();
        $this->assertSame('2099-12-25', $basket->eta_from->toDateString());
        $this->assertSame('تأخير بالجمارك', $basket->eta_note);
        $this->assertStringContainsString('25–27 كانون الأول', $this->lastText());
    }

    public function test_stage_update_without_closed_baskets(): void
    {
        $this->staff();
        $this->photo("الاسم لمى\nالسعر 100 الف");

        $this->say(BasketBot::BTN_STAGE);
        $this->assertStringContainsString('ما في سلال مسكّرة', $this->lastText());
    }

    // ── إيصالات الزبائن وتسجيل الدفعات ────────────────────

    private function submittedPayment(): \App\Models\PurchaseRequestPayment
    {
        $this->photo("الاسم لمى\nالسعر 300 الف");
        $pr = PurchaseRequest::first();

        return \App\Models\PurchaseRequestPayment::create([
            'purchase_request_id' => $pr->id, 'amount_syp' => 100000, 'method' => 'sham_cash',
            'status' => \App\Models\PurchaseRequestPayment::STATUS_SUBMITTED, 'submitted_at' => now(),
        ]);
    }

    private function tap(string $data, int $from = self::STAFF_TG): void
    {
        app(BasketBot::class)->handle(['update_id' => 9, 'callback_query' => [
            'id' => 'cb-'.uniqid(), 'from' => ['id' => $from], 'data' => $data,
            'message' => ['message_id' => 55, 'chat' => ['id' => $from, 'type' => 'private'], 'text' => 'دفعة بانتظار التأكيد'],
        ]]);
    }

    public function test_new_receipt_is_sent_to_payment_staff_with_buttons(): void
    {
        $this->staff('admin');
        $this->sent = [];
        $p = $this->submittedPayment();

        $msg = collect($this->sent)->first(fn ($r) => str_contains(json_encode($r['data'], JSON_UNESCAPED_UNICODE), 'بانتظار التأكيد'));
        $this->assertNotNull($msg);
        $this->assertStringContainsString("pay:c:link:{$p->id}", json_encode($msg['data']));
    }

    public function test_confirm_receipt_from_button(): void
    {
        $this->staff('admin');
        $p = $this->submittedPayment();

        $this->tap("pay:c:link:{$p->id}");
        $this->assertSame('confirmed', $p->fresh()->status);
        $this->assertStringContainsString('تأكدت', json_encode(end($this->sent)['data'], JSON_UNESCAPED_UNICODE));

        $this->tap("pay:c:link:{$p->id}");   // ضغطة تانية: ما بتنعاد
        $this->assertSame(1, AuditLog::where('action', 'telegram.payments.confirm')->count());
    }

    public function test_reject_receipt_asks_reason(): void
    {
        $this->staff('admin');
        $p = $this->submittedPayment();

        $this->tap("pay:r:link:{$p->id}");
        $this->assertStringContainsString('سبب الرفض', $this->lastText());
        $this->say('المبلغ ناقص');
        $this->assertSame('rejected', $p->fresh()->status);
        $this->assertStringContainsString('انرفضت', $this->lastText());
    }

    public function test_staff_without_payments_permission_cannot_confirm(): void
    {
        $this->staff();   // موظفة: بلا صلاحية مدفوعات
        $p = $this->submittedPayment();
        $this->tap("pay:c:link:{$p->id}");
        $this->assertSame('submitted', $p->fresh()->status);
    }

    public function test_record_payment_by_text_with_confirmation(): void
    {
        $this->staff();
        $this->photo("الاسم إسراء هلال\nالسعر ٥٠٠ الف");

        $this->say('دفعة اسراء هلال ١٠٠ الف شام كاش');
        $this->assertStringContainsString('100,000 ل.س</b> · شام كاش', $this->lastText());
        $this->assertStringContainsString('بعد الدفعة: <b>400,000', $this->lastText());
        $this->assertSame(0, \App\Models\PurchaseRequestPayment::count());

        $this->say('✅ سجّلي الدفعة');
        $p = \App\Models\PurchaseRequestPayment::first();
        $this->assertSame('sham_cash', $p->method);
        $this->assertEquals(100000, $p->amount_syp);
        $this->assertStringContainsString('الباقي: <b>400,000', $this->lastText());

        $this->say('دفعة حدا مو موجود 5 الف');
        $this->assertStringContainsString('ما لقيت', $this->lastText());
    }

    public function test_channel_posting_can_be_turned_off(): void
    {
        $this->staff();
        app(\App\Services\Admin\PanelSettings::class)->setChannelEnabled(false);
        $this->sent = [];
        $this->photo("الاسم ريم\nالسعر 50 الف");

        $toChannel = collect($this->sent)->filter(fn ($r) => ($r['data']['chat_id'] ?? null) == '-1001');
        $this->assertCount(0, $toChannel);
    }
}
