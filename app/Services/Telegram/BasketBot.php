<?php

namespace App\Services\Telegram;

use App\Models\AuditLog;
use App\Models\ProcurementBatch;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\Baskets\BasketCalculator;
use App\Services\Baskets\BasketExport;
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

    public const BTN_CLOSE = '🔒 تسكير السلة';

    public const BTN_CONFIRM_CLOSE = '✅ نعم، سكّري';

    public const BTN_SUMMARY = '📊 اللوحة';

    public const BTN_SHIPPING = '🚚 السلال بالشحن';

    public const BTN_STAGE = '🚚 تحديث الشحن';

    public const BTN_ETA = '📅 تغيير الموعد';

    private const STAGE_PICK = '🚚 سلة #';

    private const STAGE_TO = '➡️ ';

    public const BTN_OWING = '⏳ مين عليها باقي';

    public const BTN_MENU = '↩️ القائمة';

    public const BTN_CHANNEL = '📢 ربط قناة الفرز';

    public const BTN_SHEET = '🧾 ورقة الفرز';

    public const BTN_LABELS = '🏷️ الليبلات';

    /** أزرار اختيار السلة: «🧾 فرز سلة #12 — …» / «🏷️ ليبلات سلة #12 — …» */
    private const PICK = ['sheet' => '🧾 فرز سلة #', 'labels' => '🏷️ ليبلات سلة #'];

    public const BTN_FUND = '💰 الصندوق';

    public const BTN_ARCHIVE = '🗄️ أرشفة سلة';

    public const BTN_FUND_ADD = '➕ إضافة للصندوق';

    public const BTN_FUND_WITHDRAW = '➖ سحب من الصندوق';

    public const BTN_FUND_ADJUST = '⚖️ موازنة الصندوق';

    public const BTN_YES_ARCHIVE = '✅ نعم، أرشفي';

    public const BTN_NO = '❌ لا';

    private const ARCHIVE_PICK = '🗄️ أرشفة سلة #';

    public const NEW_CUSTOMER_PREFIX = '➕ جديدة: ';

    /** الموظفة الحالية (لأزرار القائمة حسب الصلاحية) */
    private ?User $actor = null;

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
        $this->flushAlbums();

        if (! empty($update['callback_query'])) {
            $this->handleCallback($update['callback_query']);

            return;
        }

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

            $this->actor = $user;
            $this->route($chatId, $user, $msg);
        } catch (\Throwable $e) {
            Log::error('telegram.bot_error', ['chat' => $chatId, 'error' => $e->getMessage()]);
            $this->tg->send($chatId, 'صار خطأ غير متوقع 😕 جرّبي مرة ثانية، أو كمّلي من لوحة الإدارة.');
        }
    }

    private function route(int $chatId, User $user, array $msg): void
    {
        $text = $this->canonical(trim((string) ($msg['text'] ?? '')));
        $msg['text'] = $text;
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
        if ($text === self::BTN_SUMMARY || $text === 'ملخص اليوم' || $text === '/dashboard') {
            $this->tg->send($chatId, $this->dashboard($user), $this->dashboardKeyboard($user));

            return;
        }
        if ($text === self::BTN_STAGE) {
            $this->forget($chatId);
            $this->startStage($chatId);

            return;
        }
        if (str_starts_with($text, self::STAGE_PICK) && preg_match('/#(\d+)/', $text, $m)) {
            $this->forget($chatId);
            $this->askStage($chatId, (int) $m[1]);

            return;
        }
        if ($text === self::BTN_SHIPPING) {
            $this->tg->send($chatId, $this->shippingList(), $this->dashboardKeyboard($user));

            return;
        }
        if ($text === self::BTN_OWING) {
            $this->tg->send($chatId, $user->hasPanelPermission('payments.manage') || $user->isAdmin() ? $this->owingList() : 'المبالغ للمديرة والمحاسبة فقط.', $this->dashboardKeyboard($user));

            return;
        }
        if ($text === self::BTN_MENU) {
            $this->forget($chatId);
            $this->tg->send($chatId, '👇', $this->menu());

            return;
        }
        if (in_array($text, [self::BTN_FUND, self::BTN_ARCHIVE, self::BTN_FUND_ADD, self::BTN_FUND_WITHDRAW, self::BTN_FUND_ADJUST], true)
            || str_starts_with($text, self::ARCHIVE_PICK)) {
            if (! $user->isAdmin()) {
                $this->tg->send($chatId, 'الصندوق والأرشفة للمديرة فقط.', $this->menu());

                return;
            }
            $this->forget($chatId);
            match (true) {
                $text === self::BTN_FUND => $this->showFund($chatId),
                $text === self::BTN_ARCHIVE => $this->startArchive($chatId),
                str_starts_with($text, self::ARCHIVE_PICK) => preg_match('/#(\d+)/', $text, $m) ? $this->askArchive($chatId, (int) $m[1]) : null,
                default => $this->askFundAmount($chatId, match ($text) {
                    self::BTN_FUND_ADD => 'deposit', self::BTN_FUND_WITHDRAW => 'withdraw', default => 'adjust',
                }),
            };

            return;
        }
        if ($text === self::BTN_SHEET || $text === self::BTN_LABELS) {
            $this->startFiles($chatId, $text === self::BTN_SHEET ? 'sheet' : 'labels');

            return;
        }
        foreach (self::PICK as $kind => $prefix) {
            if (str_starts_with($text, $prefix) && preg_match('/#(\d+)/', $text, $m)) {
                $this->forget($chatId);
                $this->sendFile($chatId, ProcurementBatch::find((int) $m[1]), $kind);

                return;
            }
        }
        if ($step === 'idle' && preg_match('/^(?:دفعة|دفعه|عربون|دفع)\s+(.+)$/u', $text, $m)) {
            $this->startPaymentCommand($chatId, $user, trim($m[1]));

            return;
        }
        if ($step === 'idle' && preg_match('/^(?:وصل|فاتورة|فاتوره)\s+(.+)$/u', $text, $m)) {
            $this->sendLabel($chatId, trim($m[1]), 'receipt');

            return;
        }
        if ($step === 'idle' && preg_match('/^(?:ليبل|لابل|label)\s+(.+)$/iu', $text, $m)) {
            $this->sendLabel($chatId, trim($m[1]));

            return;
        }
        if ($text === self::BTN_CLOSE) {
            $this->startClose($chatId);

            return;
        }
        if ($text === self::BTN_CHANNEL) {
            if (! $user->isAdmin()) {
                $this->tg->send($chatId, 'ربط القناة للمديرة فقط.', $this->menu());

                return;
            }
            $this->save($chatId, ['step' => 'link_channel', 'items' => []]);
            $this->tg->send($chatId, "1. ضيفي البوت <b>أدمن</b> على قناة الفرز (مع صلاحية النشر)\n2. اعملي <b>تحويل (Forward)</b> لأي منشور من القناة لهون\n\nوأنا بربطها لحالي ✨", $this->cancelOnly());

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
            if ($group && $this->hasImage($msg) && $this->albumPhoto($chatId, $user, $msg, $group)) {
                return; // صورة إضافية من ألبوم منشور
            }
        }

        // ── خطوة بخطوة ──
        match ($step) {
            'choose' => $this->onChoose($chatId, $user, $state, $text),
            'link_channel' => $this->onLinkChannel($chatId, $msg),
            'pay_reject' => $this->onPayReject($chatId, $user, $state, $text),
            'pay_confirm' => $this->onPayConfirm($chatId, $user, $state, $text),
            'pay_pick' => $this->onPayPick($chatId, $user, $state, $text),
            'stage_pick' => $this->onStagePick($chatId, $state, $text),
            'stage_note' => $this->onStageNote($chatId, $user, $state, $text),
            'eta_date' => $this->onEtaDate($chatId, $state, $text),
            'eta_reason' => $this->onEtaReason($chatId, $user, $state, $text),
            'archive_confirm' => $this->onArchiveConfirm($chatId, $user, $state, $text),
            'fund_share' => $this->onFundShare($chatId, $user, $state, $text),
            'fund_amount' => $this->onFundAmount($chatId, $state, $text),
            'fund_note' => $this->onFundNote($chatId, $user, $state, $text),
            'close_shein' => $this->onCloseShein($chatId, $state, $text),
            'close_cartons' => $this->onCloseCartons($chatId, $state, $text),
            'close_fee' => $this->onCloseFee($chatId, $state, $text),
            'close_eta' => $this->onCloseEta($chatId, $state, $text),
            'close_confirm' => $this->onCloseConfirm($chatId, $user, $state, $text),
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
        if ($this->hasImage($msg)) {
            $paths[] = $this->download($msg);
        }
        // صور ألبوم وصلت قبل الصورة التي تحمل النص
        if ($group) {
            $album = Cache::pull($this->albumKey($chatId, $group), []);
            $paths = array_merge($album['pending'] ?? [], $paths);
        }

        $fromChannel = $this->forwardedChatId($msg);
        $post['skip_team'] = $fromChannel !== null && (string) $fromChannel === (string) app(TeamChannel::class)->chatId();

        // الرقم أولاً، ثم الاسم: زبونة وحدة ← هي، أكثر ← اختاري، ولا وحدة ← جديدة
        if (! $post['phone']) {
            $matches = app(CustomerFinder::class)->byName($post['name']);
            if ($matches->count() > 1) {
                $this->askChoice($chatId, $matches, $post['name'], ['mode' => 'post', 'post' => $post, 'paths' => $paths, 'group' => $group]);

                return;
            }
            if ($matches->count() === 1) {
                $this->finalizePost($chatId, $user, $post, $paths, $group, $matches->first());

                return;
            }
        }

        $this->finalizePost($chatId, $user, $post, $paths, $group, null);
    }

    private function finalizePost(int $chatId, User $user, array $post, array $paths, ?string $group, ?User $customer): void
    {
        // صور الألبوم التي وصلت أثناء الاختيار
        if ($group) {
            $album = Cache::pull($this->albumKey($chatId, $group), []);
            $paths = array_merge($paths, $album['pending'] ?? []);
        }

        $basket = $this->openBasket($user);
        $customer ??= $this->baskets->quickCustomer($post['name'], $post['phone']);

        try {
            $pr = $this->baskets->addCustomer(
                $basket,
                $customer,
                array_map(fn ($p) => ['image_path' => $p, 'price_syp' => null, 'quantity' => 1, 'product_name' => 'قطعة'], $paths),
                trim('من تلغرام · '.$user->name.($post['note'] ? ' · '.$post['note'] : '')),
                ['agreed_total_syp' => $post['total_syp'], 'pickup_location' => $post['pickup']],
            );
        } catch (ValidationException $e) {
            $this->tg->send($chatId, '⚠️ '.collect($e->errors())->flatten()->first(), $this->menu());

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

        if ($group) {
            // ألبوم: باقي الصور عم توصل ورا بعض — التأكيد ومنشور القناة بعد ما تكمل كلها
            $this->queueConfirm($this->albumKey($chatId, $group), [
                'chat' => $chatId, 'user' => $user->id, 'basket' => $basket->id, 'pr' => $pr->id, 'customer' => $customer->id,
                'pickup' => $post['pickup'], 'extra' => $depositNote, 'skip_team' => ! empty($post['skip_team']),
            ]);

            return;
        }

        $this->confirmAdded($chatId, $user, $basket, $pr, $customer, $post['pickup'], $depositNote, ! empty($post['skip_team']));
    }

    private const CONFIRM_INDEX = 'tg:album-confirm';

    private function queueConfirm(string $albumKey, array $payload): void
    {
        $queue = Cache::get(self::CONFIRM_INDEX, []);
        $queue[$albumKey] = $payload + ['last' => microtime(true)];
        Cache::put(self::CONFIRM_INDEX, $queue, now()->addHour());
    }

    private function touchConfirm(string $albumKey): void
    {
        $queue = Cache::get(self::CONFIRM_INDEX, []);
        if (isset($queue[$albumKey])) {
            $queue[$albumKey]['last'] = microtime(true);
            Cache::put(self::CONFIRM_INDEX, $queue, now()->addHour());
        }
    }

    public function hasPendingAlbums(): bool
    {
        return Cache::get(self::CONFIRM_INDEX, []) !== [];
    }

    /**
     * يبعت تأكيد الألبومات يلي ما وصلها صور جديدة من $quiet ثانية (مع عدد الصور الصحيح)،
     * وينشرها بقناة الفرز بكل صورها. يُستدعى من حلقة الاستطلاع ومع كل تحديث جديد.
     */
    public function flushAlbums(float $quiet = 2.5): void
    {
        $queue = Cache::get(self::CONFIRM_INDEX, []);
        $ready = array_filter($queue, fn ($p) => microtime(true) - $p['last'] >= $quiet);
        if ($ready === []) {
            return;
        }
        Cache::put(self::CONFIRM_INDEX, array_diff_key($queue, $ready), now()->addHour());

        foreach ($ready as $p) {
            $basket = ProcurementBatch::find($p['basket']);
            $pr = PurchaseRequest::find($p['pr']);
            $user = User::find($p['user']);
            $customer = User::find($p['customer']);
            if (! $basket || ! $pr || ! $user || ! $customer) {
                continue;
            }
            try {
                $this->actor = $user;
                $this->confirmAdded($p['chat'], $user, $basket, $pr, $customer, $p['pickup'], $p['extra'], $p['skip_team']);
            } catch (\Throwable $e) {
                Log::error('telegram.album_confirm_error', ['error' => $e->getMessage()]);
            }
        }
    }

    /** أكثر من زبونة بنفس الاسم: أزرار باسم كل وحدة ورقمها + «جديدة» */
    private function askChoice(int $chatId, $matches, string $name, array $pending): void
    {
        $options = $matches->mapWithKeys(fn (User $u) => [$this->optionLabel($u) => $u->id])->all();
        $this->save($chatId, ['step' => 'choose', 'items' => [], 'options' => $options, 'name' => $name] + $pending);

        $rows = collect(array_keys($options))->map(fn ($l) => [['text' => $l]])->all();
        $rows[] = [['text' => self::NEW_CUSTOMER_PREFIX.$name]];
        $rows[] = [['text' => self::BTN_CANCEL]];

        $this->tg->send($chatId, "في أكثر من زبونة باسم <b>{$name}</b> — مين المقصودة؟", ['keyboard' => $rows, 'resize_keyboard' => true]);
    }

    private function onChoose(int $chatId, User $user, array $state, string $text): void
    {
        $customer = null;
        if (isset($state['options'][$text])) {
            $customer = User::find($state['options'][$text]);
        } elseif (! str_starts_with($text, self::NEW_CUSTOMER_PREFIX)) {
            $this->tg->send($chatId, 'اختاري من الأزرار تحت 👇');

            return;
        }

        $this->forget($chatId);

        if (($state['mode'] ?? '') === 'post') {
            $this->finalizePost($chatId, $user, $state['post'], $state['paths'] ?? [], $state['group'] ?? null, $customer);

            return;
        }

        // خطوة بخطوة
        $customer
            ? $this->toItems($chatId, ['step' => 'items', 'items' => [], 'customer_id' => $customer->id, 'name' => $customer->name])
            : $this->askPhone($chatId, ['step' => 'phone', 'items' => [], 'name' => $state['name']]);
    }

    private function optionLabel(User $u): string
    {
        return $u->name.' · '.($u->phone ?: 'بلا رقم').' #'.$u->id;
    }

    private function forwardedChatId(array $msg): int|string|null
    {
        return $msg['forward_origin']['chat']['id'] ?? $msg['forward_from_chat']['id'] ?? null;
    }

    // ── ربط قناة الفرز ────────────────────────────────

    private function onLinkChannel(int $chatId, array $msg): void
    {
        $channelId = $this->forwardedChatId($msg);
        $title = $msg['forward_origin']['chat']['title'] ?? $msg['forward_from_chat']['title'] ?? null;
        if (! $channelId) {
            $this->tg->send($chatId, 'لازم <b>تحويل (Forward)</b> لمنشور من القناة نفسها، مش نسخ.');

            return;
        }

        try {
            $me = $this->tg->call('getMe')['result']['id'] ?? null;
            $member = $this->tg->call('getChatMember', ['chat_id' => $channelId, 'user_id' => $me])['result']['status'] ?? null;
        } catch (\Throwable) {
            $member = null;
        }
        if (! in_array($member, ['administrator', 'creator'], true)) {
            $this->tg->send($chatId, '⚠️ البوت مو أدمن بهالقناة. ضيفيه أدمن مع صلاحية النشر، وابعتي التحويل مرة ثانية.');

            return;
        }

        try {
            $this->tg->send($channelId, '✅ البوت مربوط بقناة الفرز — كل زبونة بتنضاف وكل سلة بتتسكّر رح تنزل هون.');
        } catch (\Throwable) {
            $this->tg->send($chatId, '⚠️ ما قدرت أنشر بالقناة — تأكدي من صلاحية النشر للبوت.');

            return;
        }

        app(\App\Services\Admin\PanelSettings::class)->setTelegramChannel($channelId, $title);
        $this->forget($chatId);
        $this->tg->send($chatId, '✅ انربطت قناة الفرز'.($title ? " «{$title}»" : '').'. بعتّ فيها رسالة تجربة.', $this->menu());
    }

    // ── تسكير السلة ───────────────────────────────────

    // ── تسكير السلة: سعر شي إن ← الكراتين ← سعر الكرتون ← موعد الشحن ← تأكيد ──

    private function startClose(int $chatId): void
    {
        $basket = ProcurementBatch::where('status', ProcurementBatch::STATUS_OPEN)->latest('id')->first();
        if (! $basket) {
            $this->tg->send($chatId, 'ما في سلة مفتوحة.', $this->menu());

            return;
        }
        if ($this->calculator->calculate($basket)['summary']['pieces'] === 0) {
            $this->tg->send($chatId, 'السلة فاضية — ما في شي ينسكّر.', $this->menu());

            return;
        }

        $this->save($chatId, ['step' => 'close_shein', 'items' => [], 'basket' => $basket->id]);
        $buttons = [];
        if ($basket->shein_total_aed !== null) {
            $buttons[] = [['text' => $this->aed($basket->shein_total_aed)]];
        }
        $buttons[] = [['text' => self::BTN_SKIP], ['text' => self::BTN_CANCEL]];
        $this->tg->send($chatId, "🔒 تسكير <b>{$basket->title}</b>\n\n1️⃣ شو <b>سعر طلبية شي إن</b> بالدرهم؟\nمثلاً <code>1250</code> أو <code>1250.50</code>", ['keyboard' => $buttons, 'resize_keyboard' => true]);
    }

    private function onCloseShein(int $chatId, array $state, string $text): void
    {
        $basket = ProcurementBatch::find($state['basket']);
        if (! $basket || ! $basket->isOpen()) {
            $this->forget($chatId);
            $this->tg->send($chatId, 'السلة متسكّرة أصلاً.', $this->menu());

            return;
        }
        if ($text !== self::BTN_SKIP) {
            $aed = $this->decimal($text);
            if ($aed === null || $aed > 10_000_000) {
                $this->tg->send($chatId, 'اكتبي السعر رقماً بالدرهم، مثلاً <code>1250</code> — أو «تخطي».');

                return;
            }
            $this->baskets->update($basket, ['shein_total_aed' => $aed]);
        }

        $s = $this->calculator->calculate($basket->fresh())['summary'];
        $hint = $s['suggested_cartons'] ? "\nاقتراح: {$s['suggested_cartons']['min']}–{$s['suggested_cartons']['max']} لـ {$s['pieces']} قطعة" : '';
        $buttons = $basket->cartons_count ? [[['text' => (string) $basket->cartons_count]]] : [];
        $buttons[] = [['text' => self::BTN_CANCEL]];
        $this->save($chatId, ['step' => 'close_cartons'] + $state);
        $this->tg->send($chatId, "2️⃣ كم <b>كرتون</b>؟{$hint}", ['keyboard' => $buttons, 'resize_keyboard' => true]);
    }

    private function onCloseCartons(int $chatId, array $state, string $text): void
    {
        $n = (int) preg_replace('/\D+/', '', OrderPost::digits($text));
        if ($n < 1 || $n > 200) {
            $this->tg->send($chatId, 'اكتبي عدد الكراتين رقماً، مثلاً <code>2</code>.');

            return;
        }
        $basket = ProcurementBatch::findOrFail($state['basket']);
        $this->baskets->update($basket, ['cartons_count' => $n]);

        $this->save($chatId, ['step' => 'close_fee'] + $state);
        $this->tg->send($chatId, "3️⃣ شو <b>سعر الكرتون</b> بالدرهم؟",
            ['keyboard' => [[['text' => $this->aed($basket->fresh()->carton_fee_aed)]], [['text' => self::BTN_CANCEL]]], 'resize_keyboard' => true]);
    }

    private function onCloseFee(int $chatId, array $state, string $text): void
    {
        $fee = $this->decimal($text);
        if ($fee === null || $fee > 10000) {
            $this->tg->send($chatId, 'اكتبي سعر الكرتون رقماً بالدرهم، مثلاً <code>165</code>.');

            return;
        }
        $basket = ProcurementBatch::findOrFail($state['basket']);
        $this->baskets->update($basket, ['carton_fee_aed' => $fee]);

        // الموعد التلقائي = نفس حساب مرحلة «تم الطلب»
        $stage = \App\Models\ShipmentStage::active()->where('key', 'ordered')->first();
        $auto = $stage ? $this->baskets->etaFrom($stage, now()) : null;
        $buttons = $auto ? [[['text' => '⏱️ تلقائي: '.\App\Services\Baskets\BasketService::arabicRange($auto[0], $auto[1])]]] : [];
        $buttons[] = [['text' => self::BTN_CANCEL]];

        $this->save($chatId, ['step' => 'close_eta'] + $state);
        $this->tg->send($chatId, "4️⃣ <b>موعد وصول الشحنة</b> للزبائن؟\nاكتبي تاريخ متل <code>20/12</code> أو مدة متل <code>18-20/12</code>، أو اختاري التلقائي.",
            ['keyboard' => $buttons, 'resize_keyboard' => true]);
    }

    private function onCloseEta(int $chatId, array $state, string $text): void
    {
        $eta = null;
        if (! str_starts_with($text, '⏱️')) {
            $eta = self::parseEta($text);
            if (! $eta) {
                $this->tg->send($chatId, 'ما فهمت التاريخ 🙈 اكتبي متل <code>20/12</code> أو <code>18-20/12</code>.');

                return;
            }
        }
        $state['eta'] = $eta ? [$eta[0]->toDateString(), $eta[1]->toDateString()] : null;
        $this->askCloseConfirm($chatId, ProcurementBatch::findOrFail($state['basket']), $state);
    }

    /** «20/12» أو «18-20/12» أو «20/12/2026» ← [من، إلى] (تاريخ فات = السنة الجاية) */
    public static function parseEta(string $text): ?array
    {
        $t = OrderPost::digits(trim($text));
        if (! preg_match('#^(\d{1,2})(?:\s*[-–]\s*(\d{1,2}))?\s*/\s*(\d{1,2})(?:\s*/\s*(\d{2,4}))?$#u', $t, $m)) {
            return null;
        }
        $year = ! empty($m[4]) ? (int) (strlen($m[4]) === 2 ? '20'.$m[4] : $m[4]) : (int) now()->year;
        $month = (int) $m[3];
        $d1 = (int) $m[1];
        $d2 = ! empty($m[2]) ? (int) $m[2] : $d1;
        if (! checkdate($month, $d1, $year) || ! checkdate($month, $d2, $year) || $d2 < $d1) {
            return null;
        }
        $from = \Illuminate\Support\Carbon::create($year, $month, $d1)->startOfDay();
        $to = \Illuminate\Support\Carbon::create($year, $month, $d2)->startOfDay();
        if (empty($m[4]) && $to->lt(today())) {
            $from->addYear();
            $to->addYear();
        }

        return [$from, $to];
    }

    private function askCloseConfirm(int $chatId, ProcurementBatch $basket, array $state): void
    {
        $s = $this->calculator->calculate($basket)['summary'];
        $rate = (float) $basket->exchange_rate;
        $n = fn ($v) => number_format((int) $v);
        $eta = $state['eta'] ?? null;
        $etaText = $eta ? \App\Services\Baskets\BasketService::arabicRange(\Illuminate\Support\Carbon::parse($eta[0]), \Illuminate\Support\Carbon::parse($eta[1])) : 'تلقائي';

        $lines = [
            "🔒 تسكير <b>{$basket->title}</b>؟",
            '',
            "👥 الزبائن: {$s['customers']} · 🖼️ القطع: {$s['pieces']}",
            '',
            '🛒 طلبية شي إن: '.($s['shein_total_aed'] !== null ? '<b>'.$this->aed($s['shein_total_aed']).'</b>' : '— (ما انكتبت)'),
            "📦 الكراتين: {$s['cartons_count']} × ".$this->aed($s['carton_fee_aed']).' = '.$this->aed($s['shipping_aed']),
            '💵 التكلفة الكلية: <b>'.$this->aed($s['total_aed']).'</b> ≈ '.$n($s['cost_syp']).' ل.س',
            '',
            '💰 المطلوب من الزبائن: <b>'.$n($s['due_syp']).' ل.س</b>',
            '✅ المدفوع: '.$n($s['paid_syp']).' ل.س · ⏳ الباقي: <b>'.$n($s['balance_syp']).' ل.س</b>',
        ];
        if ($s['margin_syp'] !== null) {
            $lines[] = ($s['margin_syp'] >= 0 ? '📈 الربح المتوقع: ' : '📉 خسارة: ').'<b>'.$n(abs($s['margin_syp'])).' ل.س</b>';
        }
        $lines[] = '';
        $lines[] = "🚚 موعد الوصول: <b>{$etaText}</b>";
        if ($s['unpriced_items']) {
            $lines[] = "⚠️ {$s['unpriced_items']} صورة بلا سعر";
        }
        if ($s['customers_without_deposit']) {
            $lines[] = "⚠️ {$s['customers_without_deposit']} زبونة دفعت أقل من العربون";
        }
        $lines[] = '';
        $lines[] = 'بعد التسكير بيوصل لكل زبونة إشعار بالباقي والموعد، وبتنفتح سلة جديدة.';

        $this->save($chatId, ['step' => 'close_confirm'] + $state);
        $this->tg->send($chatId, implode("\n", $lines),
            ['keyboard' => [[['text' => self::BTN_CONFIRM_CLOSE]], [['text' => self::BTN_CANCEL]]], 'resize_keyboard' => true]);
    }

    private function aed(float|int|string|null $v): string
    {
        $v = (float) $v;

        return (floor($v) == $v ? number_format($v) : number_format($v, 2)).' د.إ';
    }

    /** «1,250.50» / «١٢٥٠» / «165 د.إ» ← 1250.5 */
    private function decimal(string $text): ?float
    {
        $t = str_replace(',', '', OrderPost::digits($text));
        if (! preg_match('/(\d+(?:\.\d+)?)/', $t, $m)) {
            return null;
        }

        return (float) $m[1];
    }

    private function onCloseConfirm(int $chatId, User $user, array $state, string $text): void
    {
        if ($text !== self::BTN_CONFIRM_CLOSE) {
            $this->tg->send($chatId, 'اضغطي «'.self::BTN_CONFIRM_CLOSE.'» أو «'.self::BTN_CANCEL.'».');

            return;
        }
        $this->forget($chatId);

        $basket = ProcurementBatch::where('status', ProcurementBatch::STATUS_OPEN)->latest('id')->first();
        if (! $basket) {
            $this->tg->send($chatId, 'السلة متسكّرة أصلاً.', $this->menu());

            return;
        }

        try {
            $eta = ! empty($state['eta']) ? [\Illuminate\Support\Carbon::parse($state['eta'][0]), \Illuminate\Support\Carbon::parse($state['eta'][1])] : null;
            $result = $this->baskets->close($basket, $user, $eta);
        } catch (ValidationException $e) {
            $this->tg->send($chatId, '⚠️ '.collect($e->errors())->flatten()->first(), $this->menu());

            return;
        }

        $this->audit($user, 'telegram.baskets.close', $basket->id, ['title' => $basket->title]);
        $closed = $result['basket'];
        $eta = $closed->eta_from ? \App\Services\Baskets\BasketService::arabicRange($closed->eta_from, $closed->eta_to ?? $closed->eta_from) : '—';
        $this->tg->send($chatId, "✅ تسكّرت <b>{$closed->title}</b>\nالتسليم المتوقع: {$eta}\nانبعت إشعار لكل الزبائن، وانفتحت «{$result['next']->title}» للطلبات الجاية.", $this->menu());
    }

    // ── ملخص اليوم (لوحة مختصرة) ─────────────────────

    /**
     * لوحة البوت: كل الشغل بنظرة وحدة — اليوم، السلة المفتوحة، السلال بالشحن،
     * يلي على الزبائن، المطلوب منك، والصندوق. كل قسم حسب صلاحية الموظفة.
     */
    private function dashboard(User $user): string
    {
        $o = app(\App\Services\Admin\OverviewService::class)->forUser($user);
        $st = $o['stats'];
        $money = $user->isAdmin() || $user->hasPanelPermission('payments.manage');
        $n = fn ($v) => number_format((int) $v);
        $lines = ['📊 <b>لوحة وصلة</b> · '.\App\Services\Baskets\BasketService::arabicRange(now(), now())];

        // اليوم
        if ($st['orders_today'] || $st['late']) {
            $lines[] = '';
            if ($st['orders_today']) {
                $t = $st['orders_today'];
                $lines[] = "🛒 طلبات اليوم: <b>{$t['total']}</b> (متجر {$t['store']} · روابط {$t['links']} · إكسبرس {$t['express']})";
            }
            if ($st['late']) {
                $lines[] = ($st['late']['total'] > 0 ? '🔴' : '🟢')." متأخرة: <b>{$st['late']['total']}</b>";
            }
        }

        // السلة المفتوحة
        if ($user->hasPanelPermission('baskets.manage')) {
            $lines[] = '';
            $open = ProcurementBatch::where('status', ProcurementBatch::STATUS_OPEN)->latest('id')->first();
            if ($open) {
                $s = $this->calculator->calculate($open)['summary'];
                $left = $open->ends_at ? (int) today()->diffInDays($open->ends_at, false) : null;
                $when = $left === null ? '' : ($left > 0 ? " · بتتسكّر بعد {$left} يوم" : ($left === 0 ? ' · بتتسكّر اليوم' : ' · ⚠️ فات موعد تسكيرها'));
                $lines[] = "🧺 <b>{$open->title}</b>{$when}";
                $lines[] = "   👥 {$s['customers']} زبونة · 🖼️ {$s['pieces']} قطعة";
                if ($money) {
                    $lines[] = '   💰 '.$n($s['due_syp']).' · ✅ '.$n($s['paid_syp']).' · ⏳ <b>'.$n($s['balance_syp']).'</b> ل.س';
                }
                if ($s['unpriced_items']) {
                    $lines[] = "   ⚠️ {$s['unpriced_items']} صورة بلا سعر";
                }
                if ($s['customers_without_deposit']) {
                    $lines[] = "   ⚠️ {$s['customers_without_deposit']} زبونة عربونها ناقص";
                }
            } else {
                $lines[] = '🧺 ما في سلة مفتوحة — أول زبونة بتفتح وحدة جديدة.';
            }

            // السلال بالشحن
            $shipping = $this->shippingBaskets();
            if ($shipping->isNotEmpty()) {
                $lines[] = '';
                $lines[] = "🚚 بالشحن: <b>{$shipping->count()}</b>";
                foreach ($shipping->take(3) as $b) {
                    $lines[] = '   • '.$b['title'].' — '.$b['stage'].($b['eta'] ? " · {$b['eta']}" : '');
                }
            }
        }

        // يلي على الزبائن
        if ($money) {
            $owing = $this->owingCustomers();
            $lines[] = '';
            $lines[] = $owing->isEmpty()
                ? '✅ ما في باقي على حدا'
                : '⏳ على الزبائن: <b>'.$n($owing->sum('balance')).' ل.س</b> ('.$owing->count().' زبونة)';
        }

        // المطلوب منك
        $lines[] = '';
        if ($o['todo']) {
            $lines[] = '📌 <b>المطلوب منك:</b>';
            foreach ($o['todo'] as $t) {
                $lines[] = "   • {$t['label']}: <b>{$t['count']}</b>";
            }
        } else {
            $lines[] = '✅ ما في شي بينتظرك';
        }

        // الصندوق
        if ($user->isAdmin()) {
            $lines[] = '';
            $lines[] = '💼 الصندوق: <b>'.$n(app(\App\Services\Baskets\FundService::class)->balance()).' ل.س</b>';
            $toArchive = ProcurementBatch::where('status', '!=', ProcurementBatch::STATUS_OPEN)->whereNull('archived_at')
                ->where('stage', 'ready')->count();
            if ($toArchive) {
                $lines[] = "   🗄️ {$toArchive} سلة جاهزة للتسليم — أرشفيها لما يكمل الدفع";
            }
        }

        return implode("\n", $lines);
    }

    private function dashboardKeyboard(User $user): array
    {
        $row = [['text' => self::BTN_SHIPPING], ['text' => self::BTN_STAGE]];
        if ($user->isAdmin() || $user->hasPanelPermission('payments.manage')) {
            $row[] = ['text' => self::BTN_OWING];
        }

        return ['keyboard' => [$row, [['text' => self::BTN_SUMMARY], ['text' => self::BTN_MENU]]], 'resize_keyboard' => true];
    }

    /** السلال المسكّرة يلي لسا ما انأرشفت: مرحلتها وموعدها */
    private function shippingBaskets(): \Illuminate\Support\Collection
    {
        $stages = \App\Models\ShipmentStage::pluck('name', 'key');

        return ProcurementBatch::where('status', '!=', ProcurementBatch::STATUS_OPEN)->whereNull('archived_at')
            ->orderBy('eta_from')->orderBy('id')->get()
            ->map(fn (ProcurementBatch $b) => [
                'basket' => $b,
                'title' => $b->title,
                'stage' => $b->stage ? ($stages[$b->stage] ?? $b->stage) : $b->statusLabel(),
                'eta' => $b->eta_from ? \App\Services\Baskets\BasketService::arabicRange($b->eta_from, $b->eta_to ?? $b->eta_from) : null,
                'late' => $b->eta_to && $b->eta_to->lt(today()) && $b->stage !== 'ready',
            ]);
    }

    private function shippingList(): string
    {
        $list = $this->shippingBaskets();
        if ($list->isEmpty()) {
            return '🚚 ما في سلال بالشحن هلق.';
        }
        $lines = ['🚚 <b>السلال بالشحن</b>', ''];
        foreach ($list as $b) {
            $s = $this->calculator->calculate($b['basket'])['summary'];
            $lines[] = ($b['late'] ? '🔴 ' : '• ')."<b>{$b['title']}</b>";
            $lines[] = "   📍 {$b['stage']}".($b['eta'] ? " · الوصول {$b['eta']}" : '').($b['late'] ? ' · متأخرة' : '');
            $lines[] = "   👥 {$s['customers']} زبونة · 🖼️ {$s['pieces']} قطعة · 📦 ".($s['cartons_count'] ?? '—').' كرتون';
            $sp = app(\App\Services\Baskets\SortingService::class)->progress($b['basket']);
            if ($sp['left'] < $sp['pieces']) {
                $lines[] = "   🧺 الفرز: ".($sp['pieces'] - $sp['left'])."/{$sp['pieces']} · 📦 {$sp['packed']}/{$sp['customers']} طرد"
                    .($sp['missing'] ? " · ❓ {$sp['missing']} ناقصة" : '').($sp['damaged'] ? " · ⚠️ {$sp['damaged']} تالفة" : '');
            }
        }
        $lines[] = '';
        $lines[] = 'لتحديث المرحلة افتحي السلة باللوحة.';

        return implode("\n", $lines);
    }

    /** كل زبونة عليها باقي بالسلال غير المؤرشفة (الأكبر أولاً) */
    private function owingCustomers(): \Illuminate\Support\Collection
    {
        $rows = collect();
        $baskets = ProcurementBatch::whereNull('archived_at')->with('purchaseRequests.customer')->get();
        foreach ($baskets as $basket) {
            $calc = $this->calculator->calculate($basket);
            foreach ($basket->purchaseRequests as $pr) {
                $bal = $calc['customers'][$pr->id]['balance_syp'] ?? 0;
                if ($bal > 0) {
                    $rows->push(['name' => $pr->customer?->name ?? '—', 'phone' => $pr->customer?->phone, 'balance' => $bal, 'basket' => $basket->title]);
                }
            }
        }

        return $rows->sortByDesc('balance')->values();
    }

    private function owingList(): string
    {
        $rows = $this->owingCustomers();
        if ($rows->isEmpty()) {
            return '✅ ما في باقي على حدا.';
        }
        $lines = ['⏳ <b>مين عليها باقي</b> — المجموع '.number_format($rows->sum('balance')).' ل.س', ''];
        foreach ($rows->take(30) as $i => $r) {
            $lines[] = ($i + 1).'. <b>'.e($r['name']).'</b> — '.number_format($r['balance']).' ل.س'
                .($r['phone'] ? ' · <code>'.e($r['phone']).'</code>' : '').' · '.e($r['basket']);
        }
        if ($rows->count() > 30) {
            $lines[] = '… و'.($rows->count() - 30).' غيرهن (الكل باللوحة ← الزبائن)';
        }

        return implode("\n", $lines);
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
            $this->touchConfirm($key);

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

        // بحث بالاسم: وحدة ← هي، أكثر ← اختاري، ولا وحدة ← زبونة جديدة (نسأل الرقم)
        $name = mb_substr($text, 0, 120);
        $matches = app(CustomerFinder::class)->byName($name);
        if ($matches->count() === 1) {
            $u = $matches->first();
            $this->toItems($chatId, $state + ['customer_id' => $u->id, 'name' => $u->name]);

            return;
        }
        if ($matches->count() > 1) {
            $this->askChoice($chatId, $matches, $name, ['mode' => 'guided']);

            return;
        }

        $this->askPhone($chatId, ['step' => 'phone', 'name' => $name] + $state);
    }

    private function askPhone(int $chatId, array $state): void
    {
        $this->save($chatId, $state);
        $this->tg->send($chatId, "زبونة جديدة 🌟 <b>{$state['name']}</b>\nورقم <b>هاتفها</b>؟", ['keyboard' => [[['text' => self::BTN_SKIP], ['text' => self::BTN_CANCEL]]], 'resize_keyboard' => true]);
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

        if (! $this->hasImage($msg)) {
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
                : $this->baskets->quickCustomer($state['name'], $state['phone'] ?? null);

            $pr = $this->baskets->addCustomer($basket, $customer, $state['items'], 'من تلغرام · '.$user->name, ['agreed_total_syp' => $total]);
        } catch (ValidationException $e) {
            $this->tg->send($chatId, '⚠️ '.collect($e->errors())->flatten()->first());

            return;
        }

        $this->forget($chatId);
        $this->confirmAdded($chatId, $user, $basket, $pr, $customer, null, '');
    }

    // ── مشترك ─────────────────────────────────────────

    private function confirmAdded(int $chatId, User $user, ProcurementBatch $basket, PurchaseRequest $pr, User $customer, ?string $pickup, string $extra, bool $skipTeam = false): void
    {
        $c = $this->calculator->calculate($basket->fresh())['customers'][$pr->id] ?? null;

        // نفس بطاقة القناة: الاسم / الرقم / الاستلام / الصور / المبالغ
        $card = TeamChannel::card($pr->fresh(['customer']), $c);
        $this->tg->send($chatId, "✅ انضافت لـ «{$basket->title}»\n\n".$card.$extra, $this->menu());

        $this->audit($user, 'telegram.baskets.customers.add', $basket->id, ['customer' => $customer->name, 'pieces' => $c['pieces'] ?? null, 'amount_syp' => $c['due_syp'] ?? null]);
        if (! $skipTeam) {
            $this->team->customerAdded($basket, $pr->fresh(), $user); // منشور محوَّل من قناة الفرز نفسها لا يُعاد نشره فيها
        }
    }

    private function openBasket(User $user): ProcurementBatch
    {
        return ProcurementBatch::where('status', ProcurementBatch::STATUS_OPEN)->latest('id')->first()
            ?? $this->baskets->create([], $user);
    }

    /**
     * تلغرام (خاصة على الكمبيوتر) قد يرسل الإيموجي بترميز مختلف (مثلاً ✅ مع U+FE0F)،
     * فنتعرّف على الزر من كلماته: «✅ تم» = «تم».
     */
    private function canonical(string $text): string
    {
        $key = fn (string $t) => preg_replace('/[^\p{Arabic}\p{L}\p{N}]+/u', '', $t);
        $k = $key($text);
        if ($k === '' || mb_strlen($k) > 40) {
            return $text;
        }
        foreach ([self::BTN_NEW, self::BTN_BASKET, self::BTN_DONE, self::BTN_CANCEL, self::BTN_SKIP, self::BTN_CLOSE,
            self::BTN_CONFIRM_CLOSE, self::BTN_SUMMARY, self::BTN_SHIPPING, self::BTN_STAGE, self::BTN_ETA, self::BTN_OWING, self::BTN_MENU, self::BTN_CHANNEL, self::BTN_SHEET, self::BTN_LABELS, self::BTN_FUND, self::BTN_ARCHIVE, self::BTN_FUND_ADD,
            self::BTN_FUND_WITHDRAW, self::BTN_FUND_ADJUST, self::BTN_YES_ARCHIVE, self::BTN_NO] as $button) {
            if ($key($button) === $k) {
                return $button;
            }
        }

        return $text;
    }

    /** صورة عادية أو صورة مرسلة «كملف» (Document بصيغة صورة) */
    private function hasImage(array $msg): bool
    {
        return ! empty($msg['photo'])
            || str_starts_with((string) ($msg['document']['mime_type'] ?? ''), 'image/');
    }

    private function download(array $msg): string
    {
        if (! empty($msg['photo'])) {
            $largest = collect($msg['photo'])->sortByDesc(fn ($p) => ($p['width'] ?? 0) * ($p['height'] ?? 0))->first();

            return $this->tg->downloadPhoto($largest['file_id'], 'baskets/telegram');
        }

        return $this->tg->downloadPhoto($msg['document']['file_id'], 'baskets/telegram');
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
            'الباقي بيتحسب لحاله، والعربون بينسجّل دفعة (اكتبي «شام كاش» جنبه إذا انبعت عليه).'.
            "\n\n<b>دفعة لزبونة:</b> <code>دفعة إسراء 100 الف شام كاش</code>".
            "\n\nبلا رقم؟ بدوّر على الزبونة بالاسم. «".self::BTN_SUMMARY.'» لكل الأرقام بنظرة وحدة، و«'.self::BTN_CLOSE.'» لتسكير السلة.';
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

    // ── إيصالات الزبائن: تأكيد / رفض من أزرار الرسالة ─────────

    private function handleCallback(array $cb): void
    {
        $fromId = (int) ($cb['from']['id'] ?? 0);
        $chatId = (int) ($cb['message']['chat']['id'] ?? $fromId);
        $messageId = (int) ($cb['message']['message_id'] ?? 0);
        $hasMedia = ! empty($cb['message']['photo']) || ! empty($cb['message']['document']);
        $original = (string) ($cb['message']['caption'] ?? $cb['message']['text'] ?? '');

        $user = User::where('telegram_user_id', $fromId)->first();
        if (! $user || ! $user->is_active || ! $user->hasPanelPermission('payments.manage')) {
            $this->tg->answerCallback($cb['id'], 'ما عندك صلاحية المدفوعات.', true);

            return;
        }
        $this->actor = $user;

        if (! preg_match('/^pay:(c|r):(link|store):(\d+)$/', (string) ($cb['data'] ?? ''), $m)) {
            $this->tg->answerCallback($cb['id']);

            return;
        }
        [, $action, $kind, $id] = $m;

        if ($action === 'r') {
            $this->save($chatId, ['step' => 'pay_reject', 'items' => [], 'kind' => $kind, 'id' => (int) $id, 'msg' => $messageId, 'media' => $hasMedia, 'original' => $original]);
            $this->tg->answerCallback($cb['id']);
            $this->tg->send($chatId, '❌ شو <b>سبب الرفض</b>؟ (بيوصل للزبونة — مثلاً «المبلغ ناقص» أو «الإيصال مو واضح»)', $this->cancelOnly());

            return;
        }

        try {
            app(\App\Services\Admin\PaymentQueueService::class)->confirm($kind, (int) $id, $user);
        } catch (ValidationException $e) {
            $this->tg->answerCallback($cb['id'], collect($e->errors())->flatten()->first() ?: 'انراجعت من قبل.', true);
            $this->tg->finishMessage($chatId, $messageId, e($original)."\n\nℹ️ هالدفعة انراجعت من قبل.", $hasMedia);

            return;
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->tg->answerCallback($cb['id'], 'الدفعة مو موجودة.', true);

            return;
        }

        $this->auditPayment($user, 'telegram.payments.confirm', $kind, (int) $id);
        $this->tg->answerCallback($cb['id'], '✅ تأكدت');
        $this->tg->finishMessage($chatId, $messageId, e($original)."\n\n✅ <b>تأكدت</b> · {$user->name} · ".now()->format('H:i'), $hasMedia);
    }

    private function onPayReject(int $chatId, User $user, array $state, string $text): void
    {
        if (! $user->hasPanelPermission('payments.manage')) {
            $this->forget($chatId);

            return;
        }
        if (mb_strlen(trim($text)) < 3) {
            $this->tg->send($chatId, 'اكتبي السبب بكم كلمة — بيوصل للزبونة.');

            return;
        }
        $this->forget($chatId);
        try {
            app(\App\Services\Admin\PaymentQueueService::class)->reject($state['kind'], $state['id'], $user, mb_substr(trim($text), 0, 255));
        } catch (ValidationException $e) {
            $this->tg->send($chatId, '⚠️ '.(collect($e->errors())->flatten()->first() ?: 'هالدفعة انراجعت من قبل.'), $this->menu());

            return;
        }
        $this->auditPayment($user, 'telegram.payments.reject', $state['kind'], $state['id'], ['reason' => $text]);
        $this->tg->finishMessage($chatId, $state['msg'], e($state['original'] ?? '')."\n\n❌ <b>انرفضت</b> · {$user->name}\nالسبب: ".e($text), (bool) ($state['media'] ?? false));
        $this->tg->send($chatId, '❌ انرفضت الدفعة وانبعت السبب للزبونة.', $this->menu());
    }

    private function auditPayment(User $user, string $action, string $kind, int $id, array $extra = []): void
    {
        AuditLog::create(['user_id' => $user->id, 'action' => $action, 'subject_type' => $kind === 'store' ? 'payment' : 'purchase_request_payment', 'subject_id' => $id,
            'details' => ['kind' => $kind] + $extra, 'status' => 200]);
    }

    // ── تسجيل دفعة بالكتابة: «دفعة إسراء 100 الف شام كاش» ─────

    private function startPaymentCommand(int $chatId, User $user, string $rest): void
    {
        $digits = OrderPost::digits($rest);
        if (! preg_match('/\d/', $digits)) {
            $this->tg->send($chatId, "اكتبي متل:\n<code>دفعة إسراء هلال 100 الف شام كاش</code>", $this->menu());

            return;
        }
        // الاسم = يلي قبل أول رقم، والمبلغ والطريقة بعده
        preg_match('/\d/', $digits, $first, PREG_OFFSET_CAPTURE);
        $at = mb_strlen(substr($digits, 0, $first[0][1]));   // digits() بتبدّل الأرقام حرف بحرف
        $name = trim(mb_substr($rest, 0, $at));
        $tail = mb_substr($rest, $at);
        $amount = OrderPost::amount($tail);
        $method = preg_match('/شام|sham/iu', $tail) ? 'sham_cash' : 'cash';
        if ($name === '' || ! $amount) {
            $this->tg->send($chatId, "ما فهمت 🙈 اكتبي متل:\n<code>دفعة إسراء هلال 100 الف شام كاش</code>", $this->menu());

            return;
        }

        $candidates = $this->payableRequests($name);
        if ($candidates->isEmpty()) {
            $this->tg->send($chatId, 'ما لقيت «'.e($name).'» بأي سلة لسا ما انأرشفت.', $this->menu());

            return;
        }
        if ($candidates->count() > 1) {
            $options = $candidates->mapWithKeys(fn (PurchaseRequest $pr) => [
                '👤 '.$pr->customer?->name.' · '.($pr->customer?->phone ?: 'بلا رقم').' · '.$pr->procurementBatch?->title.' #'.$pr->id => $pr->id,
            ])->all();
            $this->save($chatId, ['step' => 'pay_pick', 'items' => [], 'options' => $options, 'amount' => $amount, 'method' => $method]);
            $rows = collect(array_keys($options))->map(fn ($l) => [['text' => $l]])->all();
            $rows[] = [['text' => self::BTN_CANCEL]];
            $this->tg->send($chatId, 'في أكتر من وحدة — مين المقصودة؟', ['keyboard' => $rows, 'resize_keyboard' => true]);

            return;
        }

        $this->askPayConfirm($chatId, $candidates->first(), $amount, $method);
    }

    /** طلبات الزبونة بالسلال غير المؤرشفة (الأحدث أولاً) */
    private function payableRequests(string $name): \Illuminate\Support\Collection
    {
        $ids = app(CustomerFinder::class)->byName($name, 10)->pluck('id');

        return PurchaseRequest::with(['customer', 'procurementBatch'])
            ->whereIn('customer_id', $ids)
            ->whereHas('procurementBatch', fn ($q) => $q->whereNull('archived_at'))
            ->latest('id')->limit(6)->get();
    }

    private function onPayPick(int $chatId, User $user, array $state, string $text): void
    {
        $prId = $state['options'][$text] ?? null;
        if (! $prId) {
            $this->tg->send($chatId, 'اختاري من الأزرار 👇');

            return;
        }
        $this->askPayConfirm($chatId, PurchaseRequest::with(['customer', 'procurementBatch'])->findOrFail($prId), $state['amount'], $state['method']);
    }

    private function askPayConfirm(int $chatId, PurchaseRequest $pr, int $amount, string $method): void
    {
        $basket = $pr->procurementBatch;
        $c = $this->calculator->calculate($basket)['customers'][$pr->id] ?? null;
        $balance = $c['balance_syp'] ?? 0;
        $label = $method === 'sham_cash' ? 'شام كاش' : 'نقداً';

        $this->save($chatId, ['step' => 'pay_confirm', 'items' => [], 'pr' => $pr->id, 'amount' => $amount, 'method' => $method]);
        $this->tg->send($chatId,
            "💵 تسجيل دفعة؟\n\n👤 <b>".e($pr->customer?->name ?? '—')."</b> · {$basket->title}\n💰 <b>".number_format($amount)." ل.س</b> · {$label}\n⏳ الباقي عليها هلق: ".number_format($balance).' ل.س'
            .($amount <= $balance ? "\nبعد الدفعة: <b>".number_format($balance - $amount).' ل.س</b>' : "\n⚠️ المبلغ أكبر من الباقي — ما رح ينقبل."),
            ['keyboard' => [[['text' => '✅ سجّلي الدفعة']], [['text' => self::BTN_CANCEL]]], 'resize_keyboard' => true]);
    }

    private function onPayConfirm(int $chatId, User $user, array $state, string $text): void
    {
        if (! str_starts_with($text, '✅')) {
            $this->tg->send($chatId, 'اضغطي «✅ سجّلي الدفعة» أو «'.self::BTN_CANCEL.'».');

            return;
        }
        $this->forget($chatId);
        $pr = PurchaseRequest::with(['customer', 'procurementBatch'])->findOrFail($state['pr']);
        $basket = $pr->procurementBatch;
        try {
            $this->baskets->recordPayment($basket, $pr, (int) $state['amount'], $state['method'], 'من بوت تلغرام · '.$user->name, $user);
        } catch (ValidationException $e) {
            $this->tg->send($chatId, '⚠️ '.collect($e->errors())->flatten()->first(), $this->menu());

            return;
        }
        $this->audit($user, 'telegram.baskets.payments.add', $basket->id, ['customer' => $pr->customer?->name, 'amount_syp' => $state['amount'], 'method' => $state['method']]);
        $c = $this->calculator->calculate($basket->fresh())['customers'][$pr->id] ?? null;
        $this->tg->send($chatId, '✅ انسجّلت '.number_format($state['amount']).' ل.س لـ <b>'.e($pr->customer?->name ?? '').'</b>'
            ."\n⏳ الباقي: <b>".number_format($c['balance_syp'] ?? 0).' ل.س</b>', $this->menu());
    }

    // ── تحديث مراحل الشحن ─────────────────────────────

    private function startStage(int $chatId): void
    {
        $baskets = ProcurementBatch::where('status', '!=', ProcurementBatch::STATUS_OPEN)->whereNull('archived_at')->latest('id')->limit(6)->get();
        if ($baskets->isEmpty()) {
            $this->tg->send($chatId, 'ما في سلال مسكّرة بالشحن هلق. سكّري السلة أولاً.', $this->menu());

            return;
        }
        if ($baskets->count() === 1) {
            $this->askStage($chatId, $baskets->first()->id);

            return;
        }
        $names = \App\Models\ShipmentStage::pluck('name', 'key');
        $rows = $baskets->map(fn (ProcurementBatch $b) => [['text' => self::STAGE_PICK.$b->id.' — '.$b->title.' ('.($names[$b->stage] ?? 'بلا مرحلة').')']])->all();
        $rows[] = [['text' => self::BTN_CANCEL]];
        $this->tg->send($chatId, 'أي سلة بدك تحدّثي شحنها؟', ['keyboard' => $rows, 'resize_keyboard' => true]);
    }

    private function askStage(int $chatId, int $basketId): void
    {
        $basket = ProcurementBatch::find($basketId);
        if (! $basket || $basket->isOpen()) {
            $this->tg->send($chatId, 'هالسلة لسا مفتوحة — سكّريها أولاً.', $this->menu());

            return;
        }

        $stages = \App\Models\ShipmentStage::active()->get();
        $current = $stages->firstWhere('key', $basket->stage);
        $later = $current ? $stages->filter(fn ($s) => $s->sort > $current->sort)->values() : $stages;
        $eta = $basket->eta_from ? \App\Services\Baskets\BasketService::arabicRange($basket->eta_from, $basket->eta_to ?? $basket->eta_from) : '—';

        $lines = ["🚚 <b>{$basket->title}</b>", '', '📍 المرحلة الحالية: <b>'.($current?->name ?? '—').'</b>', "📅 موعد الوصول: {$eta}"];
        if ($basket->eta_note) {
            $lines[] = '📝 '.e($basket->eta_note);
        }
        $lines[] = '';
        $lines[] = 'كل المراحل:';
        foreach ($stages as $s) {
            $done = $current && $s->sort <= $current->sort;
            $lines[] = ($done ? '✅ ' : '⬜ ').$s->name;
        }

        $rows = [];
        if ($later->isNotEmpty()) {
            $lines[] = '';
            $lines[] = 'اختاري المرحلة الجديدة — بيوصل إشعار لكل زبائن السلة:';
            foreach ($later as $s) {
                $rows[] = [['text' => self::STAGE_TO.$s->name]];
            }
        } else {
            $lines[] = '';
            $lines[] = '🎉 السلة وصلت لآخر مرحلة.';
        }
        $rows[] = [['text' => self::BTN_ETA], ['text' => self::BTN_CANCEL]];

        $this->save($chatId, ['step' => 'stage_pick', 'items' => [], 'basket' => $basket->id]);
        $this->tg->send($chatId, implode("\n", $lines), ['keyboard' => $rows, 'resize_keyboard' => true]);
    }

    private function onStagePick(int $chatId, array $state, string $text): void
    {
        if ($text === self::BTN_ETA) {
            $this->save($chatId, ['step' => 'eta_date'] + $state);
            $this->tg->send($chatId, "📅 شو <b>الموعد الجديد</b>؟\nمتل <code>20/12</code> أو <code>18-20/12</code>", $this->cancelOnly());

            return;
        }
        $name = str_starts_with($text, self::STAGE_TO) ? trim(mb_substr($text, mb_strlen(self::STAGE_TO))) : $text;
        $stage = \App\Models\ShipmentStage::active()->where('name', $name)->first();
        if (! $stage) {
            $this->tg->send($chatId, 'اختاري المرحلة من الأزرار 👇');

            return;
        }

        $this->save($chatId, ['step' => 'stage_note', 'stage' => $stage->key] + $state);
        $this->tg->send($chatId, "➡️ <b>{$stage->name}</b>\n\nملاحظة؟ (مثلاً رقم البوليصة أو اسم شركة الشحن) — أو «تخطي».",
            ['keyboard' => [[['text' => self::BTN_SKIP], ['text' => self::BTN_CANCEL]]], 'resize_keyboard' => true]);
    }

    private function onStageNote(int $chatId, User $user, array $state, string $text): void
    {
        $note = $text === self::BTN_SKIP || $text === '' ? null : mb_substr($text, 0, 500);
        $basket = ProcurementBatch::findOrFail($state['basket']);
        $this->forget($chatId);

        try {
            $event = $this->baskets->advanceStage($basket, $state['stage'], $user, $note);
        } catch (ValidationException $e) {
            $this->tg->send($chatId, '⚠️ '.collect($e->errors())->flatten()->first(), $this->menu());

            return;
        }

        $basket->refresh();
        $stage = $event->stage ?? \App\Models\ShipmentStage::where('key', $state['stage'])->first();
        $eta = $basket->eta_from ? \App\Services\Baskets\BasketService::arabicRange($basket->eta_from, $basket->eta_to ?? $basket->eta_from) : '—';
        $this->audit($user, 'telegram.baskets.stages', $basket->id, ['stage' => $state['stage'], 'note' => $note, 'notified' => $event->notified_count]);
        $this->team->stageUpdated($basket, (string) $stage?->name, $eta, $note, $user);

        $this->tg->send($chatId,
            "✅ <b>{$basket->title}</b> ← {$stage?->name}\n📅 موعد الوصول: <b>{$eta}</b>\n🔔 انبعت إشعار لـ {$event->notified_count} زبونة".($note ? "\n📝 ".e($note) : ''),
            $this->menu());
    }

    private function onEtaDate(int $chatId, array $state, string $text): void
    {
        $eta = self::parseEta($text);
        if (! $eta) {
            $this->tg->send($chatId, 'ما فهمت التاريخ 🙈 اكتبي متل <code>20/12</code> أو <code>18-20/12</code>.');

            return;
        }
        $this->save($chatId, ['step' => 'eta_reason', 'eta' => [$eta[0]->toDateString(), $eta[1]->toDateString()]] + $state);
        $this->tg->send($chatId, 'شو <b>السبب</b>؟ (بيوصل للزبائن — مثلاً «تأخير بالجمارك»)', $this->cancelOnly());
    }

    private function onEtaReason(int $chatId, User $user, array $state, string $text): void
    {
        if (mb_strlen(trim($text)) < 3) {
            $this->tg->send($chatId, 'اكتبي السبب بكم كلمة — بيوصل للزبائن.');

            return;
        }
        $basket = ProcurementBatch::findOrFail($state['basket']);
        $this->forget($chatId);
        $from = \Illuminate\Support\Carbon::parse($state['eta'][0]);
        $to = \Illuminate\Support\Carbon::parse($state['eta'][1]);
        $this->baskets->setEta($basket, $from, $to, mb_substr(trim($text), 0, 255));

        $range = \App\Services\Baskets\BasketService::arabicRange($from, $to);
        $this->audit($user, 'telegram.baskets.eta', $basket->id, ['from' => $state['eta'][0], 'to' => $state['eta'][1], 'reason' => $text]);
        $this->team->stageUpdated($basket, '📅 موعد جديد', $range, $text, $user);
        $this->tg->send($chatId, "✅ الموعد الجديد لـ <b>{$basket->title}</b>: <b>{$range}</b>\n🔔 انبعت إشعار لكل الزبائن بالسبب.", $this->menu());
    }

    // ── الأرشفة والصندوق (للمديرة) ─────────────────────

    private function fund(): \App\Services\Baskets\FundService
    {
        return app(\App\Services\Baskets\FundService::class);
    }

    private function syp(int|float $v): string
    {
        return number_format((int) $v).' ل.س';
    }

    private function startArchive(int $chatId): void
    {
        $baskets = ProcurementBatch::where('status', '!=', ProcurementBatch::STATUS_OPEN)->whereNull('archived_at')->latest('id')->limit(5)->get();
        if ($baskets->isEmpty()) {
            $this->tg->send($chatId, 'ما في سلال مسكّرة لسا ما انأرشفت.', $this->menu());

            return;
        }
        if ($baskets->count() === 1) {
            $this->askArchive($chatId, $baskets->first()->id);

            return;
        }
        $rows = $baskets->map(fn (ProcurementBatch $b) => [['text' => self::ARCHIVE_PICK.$b->id.' — '.$b->title]])->all();
        $rows[] = [['text' => self::BTN_CANCEL]];
        $this->tg->send($chatId, 'أي سلة بدك تأرشفي؟', ['keyboard' => $rows, 'resize_keyboard' => true]);
    }

    private function askArchive(int $chatId, int $basketId): void
    {
        $basket = ProcurementBatch::find($basketId);
        if (! $basket || $basket->isOpen() || $basket->archived_at) {
            $this->tg->send($chatId, 'هالسلة ما بتنأرشف (مفتوحة أو مؤرشفة من قبل).', $this->menu());

            return;
        }

        $p = $this->fund()->archivePreview($basket);
        $lines = [
            "🗄️ أرشفة <b>{$basket->title}</b>؟",
            '',
            '💵 انقبض من الزبائن: <b>'.$this->syp($p['collected_syp']).'</b>',
            '🛒 التكلفة (شي إن + الكراتين): '.$this->syp($p['cost_syp']),
            ($p['profit_syp'] >= 0 ? '📈 الربح: <b>' : '📉 خسارة: <b>').$this->syp(abs($p['profit_syp'])).'</b>',
        ];
        if (! $p['cost_known']) {
            $lines[] = '⚠️ سعر طلبية شي إن ما انكتب — الربح مو دقيق. حطّيه من اللوحة أولاً.';
        }
        if ($p['owing']) {
            $lines[] = '';
            $lines[] = '⚠️ لسا في زبائن عليهن باقي ('.$this->syp($p['balance_syp']).'):';
            foreach (array_slice($p['owing'], 0, 15) as $o) {
                $lines[] = '• '.e($o['name']).' — '.$this->syp($o['balance']);
            }
            $lines[] = 'الربح محسوب من يلي انقبض فعلاً.';
        }

        $this->save($chatId, ['step' => 'archive_confirm', 'items' => [], 'basket' => $basket->id]);
        $this->tg->send($chatId, implode("\n", $lines),
            ['keyboard' => [[['text' => self::BTN_YES_ARCHIVE]], [['text' => self::BTN_CANCEL]]], 'resize_keyboard' => true]);
    }

    private function onArchiveConfirm(int $chatId, User $user, array $state, string $text): void
    {
        if ($text !== self::BTN_YES_ARCHIVE) {
            $this->tg->send($chatId, 'اضغطي «'.self::BTN_YES_ARCHIVE.'» أو «'.self::BTN_CANCEL.'».');

            return;
        }
        $basket = ProcurementBatch::findOrFail($state['basket']);
        try {
            $p = $this->fund()->archive($basket, $user);
        } catch (ValidationException $e) {
            $this->forget($chatId);
            $this->tg->send($chatId, '⚠️ '.collect($e->errors())->flatten()->first(), $this->menu());

            return;
        }
        $this->audit($user, 'telegram.baskets.archive', $basket->id, ['title' => $basket->title, 'profit_syp' => $p['profit_syp']]);

        if ($p['share_syp'] <= 0) {
            $this->forget($chatId);
            $this->tg->send($chatId, "✅ انأرشفت <b>{$basket->title}</b>.\nما في ربح ينحط منه بالصندوق.", $this->menu());

            return;
        }

        $pct = $this->fund()->percent();
        $this->save($chatId, ['step' => 'fund_share', 'items' => [], 'basket' => $basket->id, 'share' => $p['share_syp']]);
        $this->tg->send($chatId,
            "✅ انأرشفت <b>{$basket->title}</b>.\n\n💰 حصة الصندوق ({$pct}% من الربح): <b>".$this->syp($p['share_syp'])."</b>\nنحطها بالصندوق؟ أو اكتبي مبلغ تاني.",
            ['keyboard' => [[['text' => '✅ اي، ضيفي '.$this->syp($p['share_syp'])]], [['text' => self::BTN_NO]]], 'resize_keyboard' => true]);
    }

    private function onFundShare(int $chatId, User $user, array $state, string $text): void
    {
        if ($text === self::BTN_NO) {
            $this->forget($chatId);
            $this->tg->send($chatId, 'تمام، ما انضاف شي للصندوق.', $this->menu());

            return;
        }
        $amount = str_starts_with($text, '✅') ? (int) $state['share'] : OrderPost::amount($text);
        if (! $amount) {
            $this->tg->send($chatId, 'اكتبي المبلغ (مثلاً <code>50 الف</code>) أو اختاري من الأزرار.');

            return;
        }
        $basket = ProcurementBatch::findOrFail($state['basket']);
        try {
            $entry = $this->fund()->addBasketShare($basket, $amount, $user);
        } catch (ValidationException $e) {
            $this->forget($chatId);
            $this->tg->send($chatId, '⚠️ '.collect($e->errors())->flatten()->first(), $this->menu());

            return;
        }
        $this->forget($chatId);
        $this->audit($user, 'telegram.fund.basket_share', $basket->id, ['amount_syp' => $amount]);
        $this->tg->send($chatId, '💰 انضاف '.$this->syp($amount)." للصندوق.\nالرصيد: <b>".$this->syp($entry->balance_after_syp).'</b>', $this->menu());
    }

    private function showFund(int $chatId): void
    {
        $entries = \App\Models\FundEntry::with('basket')->latest('id')->limit(10)->get();
        $lines = ['💰 <b>صندوق وصلة</b>', 'الرصيد: <b>'.$this->syp($this->fund()->balance()).'</b>', ''];
        if ($entries->isEmpty()) {
            $lines[] = 'لسا ما في حركات.';
        } else {
            $lines[] = 'آخر الحركات:';
            foreach ($entries as $e) {
                $sign = $e->amount_syp >= 0 ? '🟢 +' : '🔴 −';
                $lines[] = $sign.number_format(abs($e->amount_syp)).' · '.(\App\Models\FundEntry::LABELS[$e->type] ?? $e->type)
                    .($e->note ? ' · '.e($e->note) : '').' · '.$e->created_at->format('j/n');
            }
        }

        $this->tg->send($chatId, implode("\n", $lines), ['keyboard' => [
            [['text' => self::BTN_FUND_ADD], ['text' => self::BTN_FUND_WITHDRAW]],
            [['text' => self::BTN_FUND_ADJUST]],
            [['text' => self::BTN_CANCEL]],
        ], 'resize_keyboard' => true]);
    }

    private function askFundAmount(int $chatId, string $kind): void
    {
        $this->save($chatId, ['step' => 'fund_amount', 'items' => [], 'kind' => $kind]);
        $q = match ($kind) {
            'deposit' => 'قديش بدك <b>تضيفي</b> للصندوق؟',
            'withdraw' => 'قديش بدك <b>تسحبي</b> من الصندوق؟ (الرصيد '.$this->syp($this->fund()->balance()).')',
            default => "شو <b>الرصيد الفعلي</b> يلي بالصندوق هلق؟\n(الرصيد بالدفتر ".$this->syp($this->fund()->balance()).' — منسجّل الفرق)',
        };
        $this->tg->send($chatId, $q."\nمثلاً <code>250 الف</code>", $this->cancelOnly());
    }

    private function onFundAmount(int $chatId, array $state, string $text): void
    {
        $digits = OrderPost::digits(trim($text));
        $amount = ($state['kind'] === 'adjust' && preg_match('/^0+$/', $digits)) ? 0 : OrderPost::amount($text);
        if ($amount === null) {
            $this->tg->send($chatId, 'اكتبي المبلغ رقماً، مثلاً <code>250 الف</code>.');

            return;
        }
        $this->save($chatId, ['step' => 'fund_note', 'amount' => $amount] + $state);
        $optional = $state['kind'] === 'deposit';
        $this->tg->send($chatId, $optional ? 'ملاحظة؟ (مثلاً «من حساب لينا») أو «تخطي».' : 'شو <b>السبب</b>؟ (إلزامي)',
            $optional ? ['keyboard' => [[['text' => self::BTN_SKIP], ['text' => self::BTN_CANCEL]]], 'resize_keyboard' => true] : $this->cancelOnly());
    }

    private function onFundNote(int $chatId, User $user, array $state, string $text): void
    {
        $note = $text === self::BTN_SKIP ? null : trim($text);
        try {
            $entry = match ($state['kind']) {
                'deposit' => $this->fund()->deposit($state['amount'], $note, $user),
                'withdraw' => $this->fund()->withdraw($state['amount'], (string) $note, $user),
                default => $this->fund()->adjustTo($state['amount'], (string) $note, $user),
            };
        } catch (ValidationException $e) {
            $this->tg->send($chatId, '⚠️ '.collect($e->errors())->flatten()->first());

            return;
        }
        $this->forget($chatId);
        AuditLog::create(['user_id' => $user->id, 'action' => 'telegram.fund.'.$state['kind'], 'subject_type' => 'fund', 'subject_id' => $entry->id,
            'details' => ['amount_syp' => $entry->amount_syp, 'note' => $note], 'status' => 201]);

        $label = \App\Models\FundEntry::LABELS[$entry->type];
        $this->tg->send($chatId, "✅ {$label}: ".($entry->amount_syp >= 0 ? '+' : '−').number_format(abs($entry->amount_syp))." ل.س\nالرصيد: <b>".$this->syp($entry->balance_after_syp).'</b>', $this->menu());
    }

    // ── ملفات السلة (ورقة الفرز + الليبلات) ─────────────

    private function startFiles(int $chatId, string $kind): void
    {
        $baskets = ProcurementBatch::whereHas('purchaseRequests')->latest('id')->limit(3)->get();
        if ($baskets->isEmpty()) {
            $this->tg->send($chatId, 'ما في سلال فيها زبائن لسا.', $this->menu());

            return;
        }
        if ($baskets->count() === 1) {
            $this->sendFile($chatId, $baskets->first(), $kind);

            return;
        }

        $rows = $baskets->map(fn (ProcurementBatch $b) => [['text' => self::PICK[$kind].$b->id.' — '.$b->title.' ('.$b->statusLabel().')']])->all();
        $rows[] = [['text' => self::BTN_CANCEL]];
        $this->tg->send($chatId, 'أي سلة؟', ['keyboard' => $rows, 'resize_keyboard' => true]);
    }

    /** ملف واحد: ورقة الفرز (sheet) أو ليبلات كل الزبائن (labels) */
    private function sendFile(int $chatId, ?ProcurementBatch $basket, string $kind): void
    {
        if (! $basket || ! $basket->purchaseRequests()->exists()) {
            $this->tg->send($chatId, 'السلة فاضية — ما في شي ينطبع.', $this->menu());

            return;
        }

        $this->tg->call('sendChatAction', ['chat_id' => $chatId, 'action' => 'upload_document']);
        $export = app(BasketExport::class);

        if ($kind === 'sheet') {
            $s = $this->calculator->calculate($basket)['summary'];
            $n = fn ($v) => number_format((int) $v);
            $file = $export->sheet($basket);
            $caption = "🧾 <b>ورقة الفرز</b> · {$basket->title}\n{$s['customers']} زبونة · {$s['pieces']} قطعة\n"
                ."المطلوب {$n($s['due_syp'])} · المدفوع {$n($s['paid_syp'])} · <b>الباقي {$n($s['balance_syp'])}</b> ل.س";
        } else {
            // ليبل الشحن + وصل الزبونة لكل وحدة (صفحتين)، أبيض وأسود للطابعة الحرارية
            $file = $export->receipts($basket, null, true);
            $caption = "🏷️ <b>ليبلات ووصولات الزبائن</b> · {$basket->title}\nلكل زبونة: ليبل الشحن (برّا الطرد) + الوصل (جوّا الطرد) — 10×15 سم\nلوحدة بس: <code>ليبل الاسم</code> أو <code>وصل الاسم</code>";
        }

        try {
            $this->tg->sendDocument($chatId, $file['path'], $file['name'], $caption);
        } finally {
            @unlink($file['path']);
        }
    }

    private function sendLabel(int $chatId, string $name, string $kind = 'label'): void
    {
        $customerIds = app(CustomerFinder::class)->byName($name)->pluck('id');
        $pr = PurchaseRequest::whereIn('customer_id', $customerIds)->whereNotNull('procurement_batch_id')->latest('id')->first();
        if (! $pr) {
            $this->tg->send($chatId, "ما لقيت «{e($name)}» بأي سلة.", $this->menu());

            return;
        }

        $file = $kind === 'receipt'
            ? app(BasketExport::class)->receipts($pr->procurementBatch, $pr->id)
            : app(BasketExport::class)->labels($pr->procurementBatch, $pr->id);
        try {
            $this->tg->sendDocument($chatId, $file['path'], $file['name'], ($kind === 'receipt' ? '🧾 وصل ' : '🏷️ ليبل ').e($pr->customer?->name ?? $name));
        } finally {
            @unlink($file['path']);
        }
    }

    private function menu(): array
    {
        $rows = [
            [['text' => self::BTN_NEW]],
            [['text' => self::BTN_BASKET], ['text' => self::BTN_CLOSE]],
            [['text' => self::BTN_SHEET], ['text' => self::BTN_LABELS]],
            [['text' => self::BTN_STAGE], ['text' => self::BTN_SUMMARY]],
        ];
        if ($this->actor?->isAdmin()) {
            $rows[] = [['text' => self::BTN_FUND], ['text' => self::BTN_ARCHIVE]];
            if (app(\App\Services\Admin\PanelSettings::class)->channelEnabled()) {
                $rows[] = [['text' => self::BTN_CHANNEL]];
            }
        }

        return ['keyboard' => $rows, 'resize_keyboard' => true];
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
