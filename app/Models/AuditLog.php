<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** سطر في سجل النشاط — يُكتب مرة واحدة ولا يتغيّر. */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'action', 'subject_type', 'subject_id', 'details', 'status', 'ip'];

    protected $casts = ['details' => 'array'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('سجل النشاط لا يُعدَّل.'));
        static::deleting(fn () => throw new LogicException('سجل النشاط لا يُحذف.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
