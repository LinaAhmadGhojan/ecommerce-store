<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** إشعار للزبونة عند تسكير السلة أو تحديث مرحلتها (يظهر في إشعارات التطبيق). */
class BasketUpdateNotification extends Notification
{
    use Queueable;

    public function __construct(
        public int $purchaseRequestId,
        public string $stageKey,
        public string $title,
        public string $body,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'basket_stage',
            'purchase_request_id' => $this->purchaseRequestId,
            'status' => $this->stageKey,
            'status_label' => $this->title,
            'title' => $this->title,
            'body' => $this->body,
            'action_url' => '/my-requests',
        ];
    }
}
