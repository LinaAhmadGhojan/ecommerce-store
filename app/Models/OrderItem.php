<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    use HasFactory;

    public const SOURCE_LOCAL = 'local';
    public const SOURCE_EXTERNAL = 'external';

    protected $fillable = [
        'order_id',
        'stock_reserved',
        'source_type',
        'platform_id',
        'product_id',
        'product_variant_id',
        'product_name',
        'external_url',
        'purchase_request_item_id',
        'quantity',
        'unit_price',
        'line_total',
        'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
        'stock_reserved' => 'boolean',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    /** المنتج حتى لو أُخفي (حذف ناعم) — حتى تبقى الطلبات القديمة كاملة. */
    public function product()
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * نسخة ثابتة من بيانات المنتج لحظة الطلب (الصورة، اللون/المقاس، رقم SKU).
     *
     * @return array<string, mixed>|null
     */
    public static function localSnapshot(?Product $product, ?ProductVariant $variant): ?array
    {
        if (! $product) {
            return null;
        }

        $option = trim(implode(': ', array_filter([$variant?->option_name, $variant?->option_value])));

        return array_filter([
            'image' => $product->image,
            'variant' => $option !== '' ? $option : null,
            'sku' => $variant?->sku,
            'snapshot_at' => now()->toIso8601String(),
        ], fn ($v) => $v !== null);
    }

    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function platform()
    {
        return $this->belongsTo(ExternalPlatform::class, 'platform_id');
    }

    public function purchaseRequestItem()
    {
        return $this->belongsTo(PurchaseRequestItem::class);
    }

    public function review()
    {
        return $this->hasOne(ProductReview::class);
    }

    public function sourceLabel(): string
    {
        if ($this->source_type === self::SOURCE_EXTERNAL) {
            return $this->platform?->name ?: 'خارجي';
        }

        return 'وصلة';
    }

    public function displayName(): string
    {
        return $this->product_name
            ?: $this->product?->name
            ?: 'منتج';
    }
}
