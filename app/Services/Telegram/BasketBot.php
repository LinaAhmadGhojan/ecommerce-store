<?php

namespace App\Services\Telegram;

use App\Models\AuditLog;
use App\Models\ProcurementBatch;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\Baskets\BasketCalculator;
use App\Services\Baskets\BasketService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * بوت السلال — طريقتان:
 *
 *  1) منشور جاهز (كما في قناة الفريق): صورة أو مجموعة صور وتحتها
 *        الاسم وعد المطلق / السعر ١٢٢ الف / الرعبون / الباقي / مكان الاستلام انخل
 *     يُرسل للبوت مباشرة أو «تحويل» من القناة ← تُضاف الزبونة بكل صورها للسلة المفتوحة،
 *     والسعر مبلغها الكلي، والعربون دفعة، والباقي يُحسب.
 *
 *  2) خطوة بخطوة: ➕ زبونة جديدة ← الاسم أو الرقم ← الصور (السعر اختياري) ← ✅ تم ← المجموع (أو تخطي).
 *
 * نفس منطق اللوحة تماماً (BasketService).
 */
class BasketBot
{
    public const BTN_NEW = '➕ زبونة جديدة';

    public const BTN_BASKET = '🧺 السلة المفتوحة';

    public const BTN_DONE = '✅ تم';

    public const BTN_CANCEL = '❌ إلغاء';

    public const BTN_SKIP = 'تخطي';

    public function __construct(
        private TelegramClient $tg,
        private BasketService $baskets,
        private BasketCalculator $calculator,
        private TeamChannel $team,
    ) {
    }

    /** معالجة تحديث واحد من تلغرام (من الاستطلاع أو الـ webhook) */
    public function handle(array $update): void
    {
        $msg = $update['message'] ?? null;
        if (! $msg || ($msg['chat']['type'] ?? '') !== 'private') {
            return; // المحادثة الخاصة فقط
        }

        $chatId = $msg['chat']['id'];
        $fromId = (int) ($msg['from']['id'] ?? 0);

        try {
            $user = User::where('telegram_user_id', $fromId)->first();
            if (! $user) {
                $this->tg->send($chatId, "أهلاً 👋\nهذا بوت فريق وصلة.\n\nرقمك على تلغرام: <code>{$fromId}</code>\nأعطيه للمديرة لتربطه بحسابك من «الإعدادات ← الموظفون».");

                return;
            }
            if (! $user->is_active || ! $user->hasPanelPermission('baskets.manage')) {
                $this->tg->send($chatId, 'حسابك لا يملك صلاحية السلال. تواصلي مع المديرة.');

                return;
            }

            $this->route($chatId, $user, $msg);
        } catch (\Throwable $e) {
            Log::error('telegram.bot_error', ['chat' => $chatId, 'error' => $e->getMessage()]);
            $this->tg->send($chatId, 'صار خطأ غير متوقع 😕 جرّبي مرة ثانية، أو كمّلي من لوحة الإدارة.');
        }
    }

    private function route(int $chatId, User $user, array $msg): void
    {
        $text = trim((string) ($msg['text'] ?? ''));
        $caption = trim((string) ($msg['caption'] ?? ''));
        $state = $this->state($chatId);
        $step = $state['step'] ?? 'idle';

        // ── أزرار عامة ──
        if ($text === self::BTN_CANCEL || $text === '/cancel') {
            $this->discard($state);
            $this->forget($chatId);
            $this->tg->send($chatId, 'أُلغيت. ما انحفظ شي.', $this->menu());

            return;
        }
        if ($text === '/start' || $text === '/help') {
            $this->forget($chatId);
            $this->tg->send($chatId, $this->help($user), $this->menu());

            return;
        }
        if ($text === self::BTN_BASKET) {
            $this->tg->send($chatId, $this->basketSummary(), $this->menu());

            return;
        }
        if ($text === self::BTN_NEW) {
            $this->discard($state);
            $this->save($chatId, ['step' => 'who', 'items' => []]);
            $this->tg->send($chatId, 'اكتبي <b>اسم الزبونة</b> أو <b>رقم هاتفها</b>:', $this->cancelOnly());

            return;
        }

        // ── منشور جاهز (صورة/ألبوم/نص فيه «الاسم») — يعمل بأي وقت خارج الخطوات ──
        if (in_array($step, ['idle', 'who'], true)) {
            $post = OrderPost::parse($caption !== '' ? $caption : $text);
            $group = $msg['media_group_id'] ?? null;

            if ($post) {
                $this->forget($chatId);
                $this->onPost($chatId, $user, $post, $msg, $group);

                return;
            }
            if ($group && ! empty($msg['photo']) && $this->albumPhoto($chatId, $user, $msg, $group)) {
                return; // صورة إضافية من ألبوم منشور
            }
        }

        // ── خطوة بخطوة ──
        match ($step) {
            'who' => $this->onWho($chatId, $state, $text),
            'name' => $this->onName($chatId, $state, $text),
            'phone' => $this->onPhone($chatId, $state, $text),
            'items' => $this->onItem($chatId, $user, $state, $msg, $text),
            'total' => $this->onTotal($chatId, $user, $state, $text),
            default => $this->tg->send($chatId, "ابعتي منشور الزبونة (الصور وتحتها الاسم والسعر…)، أو اختاري من الأزرار 👇", $this->menu()),
        };
    }

    // ── 1) المنشور الجاهز ─────────────────────────────

    private function onPost(int $chatId, User $user, array $post, array $msg, ?string $group): void
    {
        $paths = [];
        if (! empty($msg['photo'])) {
            $paths[] = $this->download($msg);
        }
        // صور ألبوم وصلت قبل الصورة التي تحمل النص
        if ($group) {
            $album = Cache::pull($this->albumKey($chatId, $group), []);
            $paths = array_merge($album['pending'] ?? [], $paths);
        }

        $basket = $this->openBasket($user);
        $customer = $this->findOrCreateCustomer($basket, $post['name'], $post['phone']);

        try {
            $pr = $this->baskets->addCustomer(
                $basket,
                $customer,
                array_map(fn ($p) => ['image_path' => $p, 'price_syp' => null, 'quantity' => 1, 'product_name' => 'قطعة'], $paths),
                trim('من تلغرام · '.$user->name.($post['note'] ? ' · '.$post['note'] : '')),
                ['agreed_total_syp' => $post['total_syp'], 'pickup_location' => $post['pickup']],
            );
        } catch (ValidationException $e) {
            $this->tg->send($chatId, '⚠️ '.collect($e->errors())->flatten()->first());

            return;
        }

        // صور لاحقة من نفس الألبوم تُضاف لنفس الزبونة
        if ($group) {
            Cache::put($this->albumKey($chatId, $group), ['pr' => $pr->id, 'basket' => $basket->id, 'pending' => []], now()->addMinutes(10));
        }

        $depositNote = '';
        if ($post['deposit_syp']) {
            try {
                $this->baskets->recordPayment($basket, $pr, $post['deposit_syp'], $post['deposit_method'], 'عربون من تلغرام', $user);
                $this->audit($user, 'telegram.baskets.payments.add', $basket->id, ['customer' => $customer->name, 'amount_syp' => $post['deposit_syp']]);
            } catch (ValidationException $e) {
                $depositNote = "\n⚠️ العربون ما انسجّل: ".collect($e->errors())->flatten()->first();
            }
        }

        $this->confirmAdded($chatId, $user, $basket, $pr, $customer, $post['pickup'], $depositNote);
    }

    /** صورة من ألبوم: تُضاف لزبونة المنشور، أو تنتظر وصول النص */
    private function albumPhoto(int $chatId, User $user, array $msg, string $group): bool
    {
        $key = $this->albumKey($chatId, $group);
        $album = Cache::get($key, ['pending' => []]);
        $path = $this->download($msg);

        if (! empty($album['pr'])) {
            $basket = ProcurementBatch::find($album['basket']);
            $pr = PurchaseRequest::find($album['pr']);
            if ($basket && $pr && $basket->isOpen()) {
                $this->baskets->addItem($basket, $pr, ['image_path' => $path, 'price_syp' => null, 'quantity' => 1, 'product_name' => 'قطعة']);
            }

            return true;
        }

        $album['pending'][] = $path;
        Cache::put($key, $album, now()->addMinutes(10));

        return true;
    }

    // ── 2) خطوة بخطوة ────────────────────────────────

    private function onWho(int $chatId, array $state, string $text): void
    {
        if ($text === '') {
            $this->tg->send($chatId, 'اكتبي الاسم أو الرقم كنص — أو ابعتي منشور الزبونة كامل.');

            return;
        }

        $digits = preg_replace('/\D+/', '', $text);
        if (strlen($digits) >= 7) {
            $existing = User::where('phone', $digits)->whereHas('role', fn ($r) => $r->where('name', 'customer'))->first();
            if ($existing) {
                $this->toItems($chatId, $state + ['customer_id' => $existing->id, 'name' => $existing->name]);

                return;
            }
            $this->save($chatId, ['step' => 'name', 'phone' => $digits] + $state);
            $this->tg->send($chatId, 'زبونة جديدة 🌟 شو <b>اسمها</b>؟');

            return;
        }

        $this->save($chatId, ['step' => 'phone', 'name' => mb_substr($text, 0, 120)] + $state);
        $this->tg->send($chatId, 'ورقم <b>هاتفها</b>؟', ['keyboard' => [[['text' => self::BTN_SKIP], ['text' => self::BTN_CANCEL]]], 'resize_keyboard' => true]);
    }

    private function onName(int $chatId, array $state, string $text): void
    {
        if (mb_strlen($text) < 2) {
            $this->tg->send($chatId, 'اكتبي اسم الزبونة.');

            return;
        }
        $this->toItems($chatId, ['name' => mb_substr($text, 0, 120)] + $state);
    }

    private function onPhone(int $chatId, array $state, string $text): void
    {
        if ($text === self::BTN_SKIP) {
            $this->toItems($chatId, ['phone' => null] + $state);

            return;
        }
        $digits = preg_replace('/\D+/', '', $text);
        if (strlen($digits) < 7) {
            $this->tg->send($chatId, 'الرقم غير صحيح — اكتبيه كاملاً، أو اضغطي «'.self::BTN_SKIP.'».');

            return;
        }

        $existing = User::where('phone', $digits)->whereHas('role', fn ($r) => $r->where('name', 'customer'))->first();
        $this->toItems($chatId, ['phone' => $digits, 'customer_id' => $existing?->id, 'name' => $existing?->name ?? $state['name']] + $state);
    }

    private function toItems(int $chatId, array $state): void
    {
        $state['step'] = 'items';
        $this->save($chatId, $state);
        $this->tg->send($chatId, "تمام: <b>{$state['name']}</b> ✓\n\nابعتي <b>صور القطع</b> (السعر تحت الصورة اختياري).\nلما تخلصي اضغطي «".self::BTN_DONE.'»', $this->itemsKeyboard());
    }

    private function onItem(int $chatId, User $user, array $state, array $msg, string $text): void
    {
        if ($text === self::BTN_DONE) {
            if (empty($state['items'])) {
                $this->tg->send($chatId, 'ما في صور بعد — ابعتي صورة قطعة أولاً.');

                return;
            }
            $priced = collect($state['items'])->whereNotNull('price_syp')->count();
            if ($priced < count($state['items'])) {
                $state['step'] = 'total';
                $this->save($chatId, $state);
                $this->tg->send($chatId, 'شو <b>المجموع الكلي</b> لهالزبونة بالليرة؟ (مثلاً <code>122 الف</code>)', ['keyboard' => [[['text' => self::BTN_SKIP], ['text' => self::BTN_CANCEL]]], 'resize_keyboard' => true]);

                return;
            }
            $this->finishGuided($chatId, $user, $state, null);

            return;
        }

        if (empty($msg['photo'])) {
            $this->tg->send($chatId, 'ابعتي <b>صورة القطعة</b> — أو اضغطي «'.self::BTN_DONE.'».');

            return;
        }
        if (count($state['items'] ?? []) >= (int) config('telegram.max_items', 60)) {
            $this->tg->send($chatId, 'وصلنا للحد الأقصى من الصور — اضغطي «'.self::BTN_DONE.'».');

            return;
        }

        $caption = trim((string) ($msg['caption'] ?? ''));
        $price = ItemCaption::parse($caption);
        $state['items'][] = [
            'image_path' => $this->download($msg),
            'price_syp' => $price['price_syp'] ?? null,
            'quantity' => $price['quantity'] ?? 1,
            'price_aed' => $price['price_aed'] ?? null,
            'product_name' => $price['product_name'] ?? ($caption !== '' ? mb_substr($caption, 0, 120) : 'قطعة'),
        ];
        $this->save($chatId, $state);

        $n = count($state['items']);
        $this->tg->send($chatId, "✓ صورة {$n}".(isset($price['price_syp']) ? ' · '.number_format($price['price_syp']).' ل.س' : ''));
    }

    private function onTotal(int $chatId, User $user, array $state, string $text): void
    {
        if ($text === self::BTN_SKIP) {
            $this->finishGuided($chatId, $user, $state, null);

            return;
        }
        $total = OrderPost::amount($text);
        if (! $total) {
            $this->tg->send($chatId, 'اكتبي المبلغ بالأرقام، مثلاً <code>122 الف</code> أو <code>122000</code> — أو اضغطي «'.self::BTN_SKIP.'».');

            return;
        }
        $this->finishGuided($chatId, $user, $state, $total);
    }

    private function finishGuided(int $chatId, User $user, array $state, ?int $total): void
    {
        $basket = $this->openBasket($user);

        try {
            $customer = isset($state['customer_id'])
                ? User::findOrFail($state['customer_id'])
                : $this->findOrCreateCustomer($basket, $state['name'], $state['phone'] ?? null);

            $pr = $this->baskets->addCustomer($basket, $customer, $state['items'], 'من تلغرام · '.$user->name, ['agreed_total_syp' => $total]);
        } catch (ValidationException $e) {
            $this->tg->send($chatId, '⚠️ '.collect($e->errors())->flatten()->first());

            return;
        }

        $this->forget($chatId);
        $this->confirmAdded($chatId, $user, $basket, $pr, $customer, null, '');
    }

    // ── مشترك ─────────────────────────────────────────

    private function confirmAdded(int $chatId, User $user, ProcurementBatch $basket, PurchaseRequest $pr, User $customer, ?string $pickup, string $extra): void
    {
        $c = $this->calculator->calculate($basket->fresh())['customers'][$pr->id] ?? null;

        $lines = ["✅ انضافت <b>{$customer->name}</b> لـ «{$basket->title}»"];
        if ($c) {
            $lines[] = "الصور: {$c['pieces']} · المطلوب: <b>".number_format($c['due_syp']).' ل.س</b>';
            $lines[] = 'المدفوع: '.number_format($c['paid_syp']).' ل.س · الباقي: <b>'.number_format($c['balance_syp']).' ل.س</b>';
            if ($c['due_syp'] === 0) {
                $lines[] = '⚠️ ما في سعر — حطّيه من اللوحة قبل التسكير.';
            }
        }
        if ($pickup) {
            $lines[] = "الاستلام: {$pickup}";
        }

        $this->tg->send($chatId, implode("\n", $lines).$extra, $this->menu());

        $this->audit($user, 'telegram.baskets.customers.add', $basket->id, ['customer' => $customer->name, 'pieces' => $c['pieces'] ?? null, 'amount_syp' => $c['due_syp'] ?? null]);
        $this->team->customerAdded($basket, $pr->fresh(), $user);
    }

    private function openBasket(User $user): ProcurementBatch
    {
        return ProcurementBatch::where('status', ProcurementBatch::STATUS_OPEN)->latest('id')->first()
            ?? $this->baskets->create([], $user);
    }

    /**
     * بالرقم: الزبونة المسجّلة. بلا رقم: نفس الاسم في السلة المفتوحة نفسها (طلب ثانٍ لها)، وإلا زبونة جديدة.
     */
    private function findOrCreateCustomer(ProcurementBatch $basket, string $name, ?string $phone): User
    {
        if (! $phone) {
            $same = PurchaseRequest::where('procurement_batch_id', $basket->id)
                ->whereHas('customer', fn ($q) => $q->where('name', $name))
                ->with('customer')->first();
            if ($same) {
                return $same->customer;
            }
        }

        return $this->baskets->quickCustomer($name, $phone);
    }

    private function download(array $msg): string
    {
        $largest = collect($msg['photo'])->sortByDesc(fn ($p) => ($p['width'] ?? 0) * ($p['height'] ?? 0))->first();

        return $this->tg->downloadPhoto($largest['file_id'], 'baskets/telegram');
    }

    private function basketSummary(): string
    {
        $basket = ProcurementBatch::where('status', ProcurementBatch::STATUS_OPEN)->latest('id')->first();
        if (! $basket) {
            return 'ما في سلة مفتوحة الآن — أول زبونة بتضيفيها رح تفتح سلة جديدة.';
        }
        $s = $this->calculator->calculate($basket)['summary'];

        return "🧺 <b>{$basket->title}</b>\n".
            "الزبائن: {$s['customers']} · الصور: {$s['pieces']}\n".
            'المطلوب: '.number_format($s['due_syp']).' ل.س · المدفوع: '.number_format($s['paid_syp'])." ل.س\n".
            'الباقي: <b>'.number_format($s['balance_syp']).' ل.س</b>'.
            ($s['unpriced_items'] ? "\n⚠️ {$s['unpriced_items']} صورة بلا سعر" : '').
            ($basket->ends_at ? "\nتُسكَّر: ".$basket->ends_at->format('Y-m-d') : '');
    }

    private function help(User $user): string
    {
        return "أهلاً {$user->name} 🌸\n\n".
            "<b>أسرع طريقة:</b> ابعتي منشور الزبونة متل القناة — صورة أو مجموعة صور وتحتها:\n".
            "<code>الاسم وعد المطلق\nالسعر 122 الف\nالعربون 50 الف\nمكان الاستلام انخل</code>\n".
            "(أو اعملي «تحويل» لمنشور من القناة)\n\n".
            '<b>أو خطوة بخطوة:</b> «'.self::BTN_NEW.'» ← الاسم أو الرقم ← الصور ← «'.self::BTN_DONE."» ← المجموع.\n\n".
            'الباقي بيتحسب لحاله، والعربون بينسجّل دفعة (اكتبي «شام كاش» جنبه إذا انبعت عليه).';
    }

    private function audit(User $user, string $action, int $basketId, array $details): void
    {
        AuditLog::create(['user_id' => $user->id, 'action' => $action, 'subject_type' => 'basket', 'subject_id' => $basketId, 'details' => $details, 'status' => 201]);
    }

    private function albumKey(int $chatId, string $group): string
    {
        return "tg:album:{$chatId}:{$group}";
    }

    private function state(int $chatId): array
    {
        return Cache::get("tg:basket-bot:{$chatId}", ['step' => 'idle', 'items' => []]);
    }

    private function save(int $chatId, array $state): void
    {
        Cache::put("tg:basket-bot:{$chatId}", $state, now()->addMinutes((int) config('telegram.session_minutes', 60)));
    }

    private function forget(int $chatId): void
    {
        Cache::forget("tg:basket-bot:{$chatId}");
    }

    private function discard(array $state): void
    {
        foreach ($state['items'] ?? [] as $item) {
            if (! empty($item['image_path'])) {
                Storage::disk('public')->delete($item['image_path']);
            }
        }
    }

    private function menu(): array
    {
        return ['keyboard' => [[['text' => self::BTN_NEW]], [['text' => self::BTN_BASKET]]], 'resize_keyboard' => true];
    }

    private function itemsKeyboard(): array
    {
        return ['keyboard' => [[['text' => self::BTN_DONE], ['text' => self::BTN_CANCEL]]], 'resize_keyboard' => true];
    }

    private function cancelOnly(): array
    {
        return ['keyboard' => [[['text' => self::BTN_CANCEL]]], 'resize_keyboard' => true];
    }
}
