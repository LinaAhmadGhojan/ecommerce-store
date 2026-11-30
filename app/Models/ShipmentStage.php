<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** مرحلة شحن قابلة للضبط: الاسم، نص الرسالة، المدة حتى المرحلة التالية، الترتيب. */
class ShipmentStage extends Model
{
    protected $fillable = ['key', 'name', 'message_template', 'default_days', 'sort', 'is_active'];

    protected $casts = [
        'default_days' => 'integer',
        'sort' => 'integer',
        'is_active' => 'boolean',
    ];

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true)->orderBy('sort');
    }
}
