<?php

namespace App\Services\Telegram;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PurchaseRequestPayment;
use App\Models\User;
use App\Services\Admin\PaymentQueueService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * إيصال دفع جديد من زبونة ← رسالة بالبوت لكل موظفة عندها صلاحية المدفوعات،
 * مع صورة الإيصال وزرّين «تأكيد» و«رفض» (callback_data = pay:c|r:kind:id).
 */
class ReceiptNotifier
{
    public function __construct(private TelegramClient $tg, private PaymentQueueService $queue) {}

    public function linkPayment(PurchaseRequestPayment $p): void
    {
        $p->loadMissing('purchaseRequest.customer', 'purchaseRequest.procurementBatch');
        $pr = $p->purchaseRequest;
        $where = $pr?->procurementBatch ? 'سلة: '.e($pr->procurementBatch->title) : 'طلب رابط R-'.$pr?->id;

        $this->send(PaymentQueueService::KIND_LINK, $p->id, [
            '🧾 <b>دفعة بانتظار التأكيد</b>',
            '👤 '.e($pr?->customer?->name ?? 'زبونة').($pr?->customer?->phone ? ' · <code>'.e($pr->customer->phone).'</code>' : ''),
            '💰 <b>'.number_format((int) round((float) $p->amount_syp)).' ل.س</b> · '.$this->queue->methodLabel($p->method),
            '📦 '.$where,
            $p->customer_notes ? '📝 '.e($p->customer_notes) : null,
        ], $p->receipt_path);
    }

    public function storePayment(Payment $p): void
    {
        $order = Order::with('user')->find($p->order_id);
        $code = $p->transaction_id ?: ($p->metadata['transfer_code'] ?? null);

        $this->send(PaymentQueueService::KIND_STORE, $p->id, [
            '🧾 <b>إثبات دفع لطلب متجر #'.$p->order_id.'</b>',
            '👤 '.e($order?->user?->name ?? 'زبون').($order?->user?->phone ? ' · <code>'.e($order->user->phone).'</code>' : ''),
            '💰 <b>'.number_format((int) round((float) ($p->metadata['amount_syp'] ?? $p->amount))).' ل.س</b> · '.$this->queue->methodLabel($p->payment_method),
            $code ? '🔢 رقم العملية: <code>'.e($code).'</code>' : null,
        ], $p->receipt_path);
    }

    /** نص مختصر بعد القرار (بيحل محل الرسالة الأصلية) */
    public static function buttons(string $kind, int $id): array
    {
        return [[
            ['text' => '✅ تأكيد الاستلام', 'callback_data' => "pay:c:{$kind}:{$id}"],
            ['text' => '❌ رفض', 'callback_data' => "pay:r:{$kind}:{$id}"],
        ]];
    }

    private function send(string $kind, int $id, array $lines, ?string $receiptPath): void
    {
        if (! $this->tg->configured()) {
            return;
        }
        $staff = User::whereNotNull('telegram_user_id')->where('is_active', true)->get()
            ->filter(fn (User $u) => $u->hasPanelPermission('payments.manage'));
        if ($staff->isEmpty()) {
            return;
        }

        $caption = implode("\n", array_filter($lines));
        $file = $receiptPath && Storage::disk('public')->exists($receiptPath) ? Storage::disk('public')->path($receiptPath) : null;

        foreach ($staff as $u) {
            try {
                $this->tg->sendReceipt($u->telegram_user_id, $file, $caption, self::buttons($kind, $id));
            } catch (\Throwable $e) {
                Log::warning('telegram.receipt_notify_failed', ['user' => $u->id, 'error' => $e->getMessage()]);
            }
        }
    }
}
