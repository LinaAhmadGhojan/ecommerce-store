<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpressErrandRequest extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_SHOPPING = 'shopping';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_LABELS = [
        self::STATUS_PENDING => 'جديد',
        self::STATUS_ACCEPTED => 'مقبول',
        self::STATUS_SHOPPING => 'قيد الشراء',
        self::STATUS_DELIVERED => 'تم التسليم',
        self::STATUS_CANCELLED => 'ملغي',
    ];

    public const SERVICE_LABELS = [
        'local_errand' => 'مشوار (شراء وتوصيل)',
        'parcel_receive' => 'استلام طرد',
        'parcel_send' => 'إرسال طرد',
    ];

    public const CATEGORY_LABELS = [
        'grocery' => 'بقالة',
        'pharmacy' => 'صيدلية',
        'produce' => 'خضرة',
        'household' => 'منزل',
        'other' => 'أخرى',
    ];

    public const URGENCY_LABELS = [
        'normal' => 'عادي',
        'urgent' => 'مستعجل',
    ];

    /** الانتقالات المسموحة من لوحة الإدارة */
    public const TRANSITIONS = [
        self::STATUS_PENDING => [self::STATUS_ACCEPTED, self::STATUS_CANCELLED],
        self::STATUS_ACCEPTED => [self::STATUS_SHOPPING, self::STATUS_CANCELLED],
        self::STATUS_SHOPPING => [self::STATUS_DELIVERED, self::STATUS_CANCELLED],
        self::STATUS_DELIVERED => [],
        self::STATUS_CANCELLED => [],
    ];

    protected $fillable = [
        'user_id',
        'reference',
        'service_type',
        'category',
        'items',
        'store_preference',
        'store_name',
        'origin_governorate',
        'origin_details',
        'destination_governorate',
        'parcel_description',
        'parcel_size',
        'delivery_address',
        'contact_phone',
        'customer_note',
        'budget_syp',
        'quote_total_syp',
        'quote_breakdown',
        'shipping_carrier',
        'quote_confirmed_at',
        'urgency',
        'status',
    ];

    protected $casts = [
        'items' => 'array',
        'budget_syp' => 'integer',
        'quote_total_syp' => 'integer',
        'quote_breakdown' => 'array',
        'quote_confirmed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
