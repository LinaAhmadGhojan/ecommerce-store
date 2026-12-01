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
        return $this->tg->configured() && $this->chatId() !== null;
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

            $caption = "🛍️ <b>{$pr->customer?->name}</b> · {$basket->title}\n".
                ($c ? "الصور: {$c['pieces']}\nالمطلوب: ".number_format($c['due_syp'])." ل.س\nالمدفوع: ".number_format($c['paid_syp'])." ل.س\nالباقي: <b>".number_format($c['balance_syp']).' ل.س</b>' : '').
                ($pr->pickup_location ? "\nالاستلام: {$pr->pickup_location}" : '').
                ($c && $c['due_syp'] === 0 ? "\n⚠️ بلا سعر بعد" : '').
                "\nأضافتها: {$by->name}";

            $this->tg->sendAlbum($this->chatId(), $pr->items->pluck('image_path')->filter()->values()->all(), $caption);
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
