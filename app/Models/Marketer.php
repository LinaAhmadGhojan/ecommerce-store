<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** مسوّقة تجلب زبائن لوصلة وتأخذ نسبة من طلباتهن. */
class Marketer extends Model
{
    protected $fillable = ['name', 'phone', 'code', 'commission_percent', 'is_active', 'notes'];

    protected $casts = [
        'commission_percent' => 'float',
        'is_active' => 'boolean',
    ];

    public function customers(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(CommissionEntry::class);
    }
}
