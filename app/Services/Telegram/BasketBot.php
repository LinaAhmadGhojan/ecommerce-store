<?php

namespace App\Services\Telegram;

use App\Models\AuditLog;
use App\Models\ProcurementBatch;
use App\Models\User;
use App\Services\Baskets\BasketCalculator;
use App\Services\Baskets\BasketService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * بوت السلال: الموظفة تضيف زبونة وقطعها (صور + أسعار بالليرة) للسلة المفتوحة من تلغرام.
 *
 *   ➕ زبونة جديدة ← الاسم أو الهاتف ← الهاتف ← صور القطع (تحت كل صورة السعر: 8000 M) ← ✅ تم
 *
 * نفس منطق اللوحة تماماً (BasketService)، فالحسابات والقواعد واحدة.
 */
class BasketBot
{
    public const BTN_NEW = '➕ زبونة جديدة';

    public const BTN_BASKET = '🧺 السلة المفتوحة';

    public const BTN_DONE = '✅ تم';

    public const BTN_CANCEL = '❌ إلغاء';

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
            return; // البوت يعمل في المحادثة الخاصة فقط (لا يقرأ القنوات والمجموعات)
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
        $state = $this->state($chatId);

        if ($text === self::BTN_CANCEL || $text === '/cancel') {
            $this->discard($state);
            $this->forget($chatId);
            $this->tg->send($chatId, 'أُلغيت. ما انحفظ شي.', $this->menu());

            return;
        }
        if ($text === '/start' || $text === '/help') {
            $this->forget($chatId);
            $this->tg->send($chatId, "أهلاً {$user->name} 🌸\n\n<b>إضافة زبونة للسلة المفتوحة:</b>\n1. اضغطي «".self::BTN_NEW."»\n2. اكتبي اسمها أو رقمها\n3. ابعتي صور القطع، وتحت كل صورة السعر بالليرة والمقاس، مثلاً: <code>8000 M</code>\n   (للكمية: <code>8000 M ×2</code> — لتكلفة شي إن: <code>8000 M د50</code>)\n4. اضغطي «".self::BTN_DONE."»", $this->menu());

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

        match ($state['step'] ?? 'idle') {
            'who' => $this->onWho($chatId, $state, $text),
            'name' => $this->onName($chatId, $state, $text),
            'phone' => $this->onPhone($chatId, $state, $text),
            'items' => $this->onItem($chatId, $user, $state, $msg, $text),
            default => $this->tg->send($chatId, 'اختاري من الأزرار تحت 👇', $this->menu()),
        };
    }

    // ── خطوات المحادثة ────────────────────────────────

    private function onWho(int $chatId, array $state, string $text): void
    {
        if ($text === '') {
            $this->tg->send($chatId, 'اكتبي الاسم أو الرقم كنص.');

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
        $this->tg->send($chatId, 'ورقم <b>هاتفها</b>؟');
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
        $digits = preg_replace('/\D+/', '', $text);
        if (strlen($digits) < 7) {
            $this->tg->send($chatId, 'الرقم غير صحيح — اكتبيه كاملاً، مثلاً 0933123456.');

            return;
        }

        $existing = User::where('phone', $digits)->whereHas('role', fn ($r) => $r->where('name', 'customer'))->first();
        $this->toItems($chatId, ['phone' => $digits, 'customer_id' => $existing?->id, 'name' => $existing?->name ?? $state['name']] + $state);
    }

    private function toItems(int $chatId, array $state): void
    {
        $state['step'] = 'items';
        $this->save($chatId, $state);
        $this->tg->send(
            $chatId,
            "تمام: <b>{$state['name']}</b> ✓\n\nابعتي صور القطع، وتحت كل صورة <b>السعر بالليرة</b> والمقاس، مثلاً: <code>8000 M</code>\nبلا صورة؟ اكتبي السعر كنص.\nلما تخلصي اضغطي «".self::BTN_DONE.'»',
            $this->itemsKeyboard(),
        );
    }

    private function onItem(int $chatId, User $user, array $state, array $msg, string $text): void
    {
        if ($text === self::BTN_DONE) {
            $this->finish($chatId, $user, $state);

            return;
        }

        $isPhoto = ! empty($msg['photo']);
        $parsed = ItemCaption::parse($isPhoto ? ($msg['caption'] ?? '') : $text);

        if (! $parsed) {
            $this->tg->send($chatId, $isPhoto
                ? '📷 وصلت الصورة بس بلا سعر. ابعتيها مرة ثانية واكتبي تحتها السعر بالليرة، مثلاً: <code>8000 M</code>'
                : 'ما فهمت 🙈 اكتبي السعر بالليرة أولاً، مثلاً: <code>8000 M</code> — أو اضغطي «'.self::BTN_DONE.'».');

            return;
        }

        if (count($state['items'] ?? []) >= (int) config('telegram.max_items', 60)) {
            $this->tg->send($chatId, 'وصلنا للحد الأقصى من القطع لهذه الزبونة — اضغطي «'.self::BTN_DONE.'».');

            return;
        }

        if ($isPhoto) {
            $largest = collect($msg['photo'])->sortByDesc(fn ($p) => ($p['width'] ?? 0) * ($p['height'] ?? 0))->first();
            $parsed['image_path'] = $this->tg->downloadPhoto($largest['file_id'], 'baskets/telegram');
        }

        $state['items'][] = $parsed;
        $this->save($chatId, $state);

        $n = count($state['items']);
        $total = collect($state['items'])->sum(fn ($i) => $i['price_syp'] * $i['quantity']);
        $line = number_format($parsed['price_syp']).' ل.س'.($parsed['quantity'] > 1 ? " ×{$parsed['quantity']}" : '').($parsed['size'] ? " · {$parsed['size']}" : '');
        $this->tg->send($chatId, "✓ قطعة {$n}: {$line}\nالمجموع حتى الآن: ".number_format($total).' ل.س');
    }

    private function finish(int $chatId, User $user, array $state): void
    {
        if (empty($state['items'])) {
            $this->tg->send($chatId, 'ما في قطع بعد — ابعتي صورة مع السعر أولاً.');

            return;
        }

        $basket = ProcurementBatch::where('status', ProcurementBatch::STATUS_OPEN)->latest('id')->first()
            ?? $this->baskets->create([], $user);

        try {
            $customer = isset($state['customer_id'])
                ? User::findOrFail($state['customer_id'])
                : $this->baskets->quickCustomer($state['name'], $state['phone']);

            $pr = $this->baskets->addCustomer($basket, $customer, $state['items'], 'أُضيفت من تلغرام بواسطة '.$user->name);
        } catch (ValidationException $e) {
            $this->tg->send($chatId, '⚠️ '.collect($e->errors())->flatten()->first());

            return;
        }

        $this->forget($chatId);

        $c = $this->calculator->calculate($basket->fresh())['customers'][$pr->id] ?? null;
        $this->tg->send(
            $chatId,
            "✅ انضافت <b>{$customer->name}</b> لـ «{$basket->title}»\n".
            ($c ? "القطع: {$c['pieces']} · المطلوب: <b>".number_format($c['due_syp']).' ل.س</b> · الباقي: '.number_format($c['balance_syp']).' ل.س' : ''),
            $this->menu(),
        );

        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'telegram.baskets.customers.add',
            'subject_type' => 'basket',
            'subject_id' => $basket->id,
            'details' => ['customer' => $customer->name, 'pieces' => count($state['items']), 'amount_syp' => $c['due_syp'] ?? null],
            'status' => 201,
        ]);

        $this->team->customerAdded($basket, $pr, $user);
    }

    // ── مساعدات ───────────────────────────────────────

    private function basketSummary(): string
    {
        $basket = ProcurementBatch::where('status', ProcurementBatch::STATUS_OPEN)->latest('id')->first();
        if (! $basket) {
            return 'ما في سلة مفتوحة الآن — أول زبونة تضيفيها رح تفتح سلة جديدة.';
        }
        $s = $this->calculator->calculate($basket)['summary'];

        return "🧺 <b>{$basket->title}</b>\n".
            "الزبائن: {$s['customers']} · القطع: {$s['pieces']}\n".
            'المطلوب: '.number_format($s['due_syp']).' ل.س · المدفوع: '.number_format($s['paid_syp'])." ل.س\n".
            'الباقي: <b>'.number_format($s['balance_syp']).' ل.س</b>'.
            ($basket->ends_at ? "\nتُسكَّر: ".$basket->ends_at->format('Y-m-d') : '');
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

    /** صور محادثة أُلغيت لا تبقى على القرص */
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
