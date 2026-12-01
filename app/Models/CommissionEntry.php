<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * قيد في محفظة المسوّقة. لا يُحذف ولا يتغيّر مبلغه — التصحيح يكون بقيد جديد.
 * الشيء الوحيد الذي يتغيّر: حالة العمولة (معلّقة ← متاحة، أو ← ملغاة).
 */
class CommissionEntry extends Model
{
    public const KIND_COMMISSION = 'commission';

    public const KIND_PAYOUT = 'payout';

    public const KIND_ADJUSTMENT = 'adjustment';

    public const STATUS_PENDING = 'pending';

    public const STATUS_AVAILABLE = 'available';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_POSTED = 'posted';

    public const STATUS_LABELS = [
        self::STATUS_PENDING => 'معلّقة حتى التسليم',
        self::STATUS_AVAILABLE => 'متاحة',
        self::STATUS_CANCELLED => 'ملغاة',
        self::STATUS_POSTED => 'مُسجّلة',
    ];

    protected $fillable = [
        'marketer_id', 'kind', 'status', 'amount_syp', 'base_syp', 'percent', 'source_type', 'source_id',
        'customer_id', 'method', 'reference', 'note', 'created_by', 'available_at',
    ];

    protected $casts = [
        'amount_syp' => 'float',
        'base_syp' => 'float',
        'percent' => 'float',
        'available_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('قيود محفظة المسوّقة لا تُحذف — أضيفي قيد تصحيح.'));
        static::updating(function (self $e) {
            if ($e->isDirty(['amount_syp', 'marketer_id', 'kind'])) {
                throw new LogicException('مبلغ القيد لا يتغيّر — أضيفي قيد تصحيح.');
            }
        });
    }

    public function marketer(): BelongsTo
    {
        return $this->belongsTo(Marketer::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
