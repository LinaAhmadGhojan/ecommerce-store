<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** إشعار للزبونة عند تغيّر حالة طلب الإكسبرس من لوحة الإدارة. */
class ExpressStatusNotification extends Notification
{
    use Queueable;

    private const TITLES = [
        'accepted' => 'قبلنا طلب الإكسبرس',
        'shopping' => 'عم نشتري طلبك',
        'delivered' => 'تم تسليم طلبك',
        'cancelled' => 'تم إلغاء طلب الإكسبرس',
    ];

    public function __construct(public int $errandId, public string $reference, public string $status, public ?string $note = null)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $title = self::TITLES[$this->status] ?? 'تحديث طلب الإكسبرس';

        return [
            'type' => 'express_status',
            'status' => $this->status,
            'status_label' => $title,
            'title' => $title,
            'body' => trim("طلب {$this->reference}".($this->note ? " — {$this->note}" : '')),
            'action_url' => '/express/errands/mine',
        ];
    }
}
