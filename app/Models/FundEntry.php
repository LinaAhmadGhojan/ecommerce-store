<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** حركة بصندوق وصلة — دفتر ثابت (لا تعديل ولا حذف). */
class FundEntry extends Model
{
    public const UPDATED_AT = null;

    public const TYPE_BASKET_SHARE = 'basket_share';

    public const TYPE_DEPOSIT = 'deposit';

    public const TYPE_WITHDRAW = 'withdraw';

    public const TYPE_ADJUST = 'adjust';

    public const LABELS = [
        self::TYPE_BASKET_SHARE => 'حصة سلة',
        self::TYPE_DEPOSIT => 'إضافة',
        self::TYPE_WITHDRAW => 'سحب',
        self::TYPE_ADJUST => 'موازنة',
    ];

    protected $fillable = ['type', 'amount_syp', 'balance_after_syp', 'procurement_batch_id', 'note', 'user_id'];

    protected $casts = [
        'amount_syp' => 'integer',
        'balance_after_syp' => 'integer',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('حركات الصندوق لا تُعدَّل — سجّلي موازنة.'));
        static::deleting(fn () => throw new LogicException('حركات الصندوق لا تُحذف — سجّلي موازنة.'));
    }

    public function basket()
    {
        return $this->belongsTo(ProcurementBatch::class, 'procurement_batch_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
