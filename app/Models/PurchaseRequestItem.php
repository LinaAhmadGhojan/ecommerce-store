<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PurchaseRequestItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'purchase_request_id',
        'product_name',
        'external_product_id',
        'variant_data',
        'quantity',
        'source_price',
        'service_fee',
        'shipping_fee',
        'final_price',
        'final_price_syp',
        'image_path',
        'size',
        'color',
        'kind',
        'price_aed',
        'price_syp',
        'shipping_share_aed',
        'sort_status',
    ];

    protected $casts = [
        'variant_data' => 'array',
        'quantity' => 'integer',
        'price_aed' => 'float',
        'price_syp' => 'float',
        'shipping_share_aed' => 'float',
        'final_price' => 'float',
        'final_price_syp' => 'float',
    ];

    public const KIND_PRODUCT = 'product';

    public const KIND_ACCESSORY = 'accessory';

    public function purchaseRequest()
    {
        return $this->belongsTo(PurchaseRequest::class);
    }

    public function externalProduct()
    {
        return $this->belongsTo(ExternalProduct::class);
    }
}
