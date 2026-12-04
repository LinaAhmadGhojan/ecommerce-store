<?php

namespace App\Services\Telegram;

use App\Models\ProcurementBatch;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\Baskets\BasketCalculator;
use Illuminate\Support\Facades\Log;

/**
 * نشر في قناة/مجموعة الفريق (TELEGRAM_TEAM_CHAT_ID): كل زبونة تُضاف (صورها + المبلغ + العربون والباقي)،
 * وكل سلة تُسكَّر. للمتابعة والفرز فقط — النظام يبقى المرجع.
 * لا يُفشل أي عملية أبداً: إن لم يُضبط أو فشل تلغرام، يُسجَّل تحذير ويكمل كل شيء.
 */
class TeamChannel
{
    public function __construct(private TelegramClient $tg, private BasketCalculator $calculator)
    {
    }

    public function enabled(): bool
    {
        return $this->tg->configured() && $this->chatId() !== null
            && app(\App\Services\Admin\PanelSettings::class)->channelEnabled();
    }

    /** القناة المربوطة من البوت أولاً، ثم .env */
    public function chatId(): int|string|null
    {
        return app(\App\Services\Admin\PanelSettings::class)->telegramChannel()['id'] ?? null;
    }

    public function customerAdded(ProcurementBatch $basket, PurchaseRequest $pr, User $by): void
    {
        if (! $this->enabled()) {
            return;
        }

        try {
            $pr->loadMissing('customer', 'items');
            $c = $this->calculator->calculate($basket->fresh())['customers'][$pr->id] ?? null;

            $caption = self::card($pr, $c)."
<i>{$basket->title} · أضافتها: {$by->name}</i>";

            $this->tg->sendAlbum($this->chatId(), $pr->items->pluck('image_path')->filter()->values()->all(), $caption);
        } catch (\Throwable $e) {
            Log::warning('telegram.team_post_failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * نص الزبونة بنفس ترتيب منشورات الفريق:
     * الاسم / الرقم / الاستلام / عدد الصور / المطلوب / المدفوع / الباقي
     */
    public static function card(PurchaseRequest $pr, ?array $c): string
    {
        $n = fn ($v) => number_format((int) $v);
        $lines = ['👤 الاسم: <b>'.e($pr->customer?->name ?? '—').'</b>'];
        $lines[] = '📞 الرقم: '.($pr->customer?->phone ? '<code>'.e($pr->customer->phone).'</code>' : '—');
        $lines[] = '📍 الاستلام: '.($pr->pickup_location ? e($pr->pickup_location) : '—');
        if ($c) {
            $lines[] = "🖼️ الصور: {$c['pieces']}";
            $lines[] = '💰 المطلوب: <b>'.$n($c['due_syp']).' ل.س</b>';
            $lines[] = '✅ المدفوع: '.$n($c['paid_syp']).' ل.س';
            $lines[] = '⏳ الباقي: <b>'.$n($c['balance_syp']).' ل.س</b>';
            if ($c['due_syp'] === 0) {
                $lines[] = '⚠️ ما في سعر — حطّيه من اللوحة قبل التسكير.';
            }
        }

        return implode("
", $lines);
    }

    public function stageUpdated(ProcurementBatch $basket, string $stage, string $eta, ?string $note, User $by): void
    {
        if (! $this->enabled()) {
            return;
        }

        try {
            $this->tg->send($this->chatId(),
                "🚚 <b>{$basket->title}</b> ← {$stage}\n📅 الوصول: {$eta}".($note ? "\n📝 ".e($note) : '')."\n<i>حدّثتها: {$by->name}</i>");
        } catch (\Throwable $e) {
            Log::warning('telegram.team_post_failed', ['error' => $e->getMessage()]);
        }
    }

    public function basketClosed(ProcurementBatch $basket, User $by): void
    {
        if (! $this->enabled()) {
            return;
        }

        try {
            $s = $this->calculator->calculate($basket->fresh())['summary'];
            $this->tg->send($this->chatId(),
                "🔒 تسكّرت <b>{$basket->title}</b>\n".
                "الزبائن: {$s['customers']} · القطع: {$s['pieces']} · الكراتين: ".($s['cartons_count'] ?? '—')."\n".
                'طلبية شي إن: '.number_format($s['total_aed'], 2)." د.إ\n".
                'المطلوب من الزبائن: '.number_format($s['due_syp']).' ل.س · الباقي: <b>'.number_format($s['balance_syp'])." ل.س</b>\n".
                "سكّرتها: {$by->name}");
        } catch (\Throwable $e) {
            Log::warning('telegram.team_post_failed', ['error' => $e->getMessage()]);
        }
    }
}
