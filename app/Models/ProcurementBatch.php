<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProcurementBatch extends Model
{
    public const STATUS_OPEN = 'open';
    public const STATUS_PURCHASING = 'purchasing';
    public const STATUS_PURCHASED = 'purchased';
    public const STATUS_SHIPPED = 'shipped';
    public const STATUS_CLOSED = 'closed';

    public const STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_PURCHASING,
        self::STATUS_PURCHASED,
        self::STATUS_SHIPPED,
        self::STATUS_CLOSED,
    ];

    public const STATUS_LABELS = [
        self::STATUS_OPEN => 'مفتوحة — تجمعي طلبات',
        self::STATUS_PURCHASING => 'قيد الشراء',
        self::STATUS_PURCHASED => 'تم الشراء',
        self::STATUS_SHIPPED => 'بالشحن',
        self::STATUS_CLOSED => 'مُسكّرة',
    ];

    protected $fillable = [
        'reference',
        'title',
        'status',
        'total_aed',
        'shein_total_aed',
        'external_order_ref',
        'notes',
        'purchased_at',
        'starts_at',
        'ends_at',
        'exchange_rate',
        'carton_fee_aed',
        'cartons_count',
        'product_fee_syp',
        'accessory_fee_syp',
        'closed_at',
        'closed_by',
        'stage',
        'stage_at',
        'eta_from',
        'eta_to',
        'eta_note',
        'created_by',
    ];

    protected $casts = [
        'total_aed' => 'float',
        'shein_total_aed' => 'float',
        'purchased_at' => 'datetime',
        'starts_at' => 'date',
        'ends_at' => 'date',
        'exchange_rate' => 'float',
        'carton_fee_aed' => 'float',
        'cartons_count' => 'integer',
        'product_fee_syp' => 'float',
        'accessory_fee_syp' => 'float',
        'closed_at' => 'datetime',
        'archived_at' => 'datetime',
        'stage_at' => 'datetime',
        'eta_from' => 'date',
        'eta_to' => 'date',
    ];

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function stageEvents(): HasMany
    {
        return $this->hasMany(StageEvent::class)->orderBy('happened_at')->orderBy('id');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function purchaseRequests(): HasMany
    {
        return $this->hasMany(PurchaseRequest::class);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function totalAedFromRequests(): float
    {
        return (float) $this->purchaseRequests()->sum('final_price');
    }

    public static function nextReference(): string
    {
        $date = now()->format('Ymd');
        $count = static::query()->whereDate('created_at', today())->count() + 1;

        return sprintf('BATCH-%s-%03d', $date, $count);
    }
}
