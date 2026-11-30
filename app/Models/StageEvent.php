<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سجل: متى وصلت السلة لكل مرحلة، ومن حدّثها، وكم زبونة أُبلغت. */
class StageEvent extends Model
{
    protected $fillable = ['procurement_batch_id', 'shipment_stage_id', 'happened_at', 'note', 'user_id', 'notified_count'];

    protected $casts = [
        'happened_at' => 'datetime',
        'notified_count' => 'integer',
    ];

    public function stage(): BelongsTo
    {
        return $this->belongsTo(ShipmentStage::class, 'shipment_stage_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
