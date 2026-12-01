<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** إشعار للزبونة بعد مراجعة دفعتها: تأكيد أو رفض مع السبب. */
class PaymentReviewedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $reference,
        public int $amountSyp,
        public bool $confirmed,
        public ?string $reason = null,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $amount = number_format($this->amountSyp).' ل.س';

        return [
            'type' => 'payment_reviewed',
            'status' => $this->confirmed ? 'confirmed' : 'rejected',
            'status_label' => $this->confirmed ? 'تم تأكيد دفعتك' : 'لم نتمكن من تأكيد دفعتك',
            'title' => $this->confirmed ? 'تم تأكيد دفعتك ✓' : 'لم نتمكن من تأكيد دفعتك',
            'body' => $this->confirmed
                ? "استلمنا {$amount} لطلب {$this->reference}. شكراً لك!"
                : "دفعة {$amount} لطلب {$this->reference}: {$this->reason}. يمكنك رفع إيصال جديد.",
            'action_url' => '/my-requests',
        ];
    }
}
