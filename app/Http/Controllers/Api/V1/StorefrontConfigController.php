<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\CurrencyService;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/config — what the storefront needs before it can show a price or take an order.
 * Same values the Blade layout puts on window.WASLA_* for the Vue storefront, as one JSON
 * so a separate frontend (Next.js) can use them.
 */
class StorefrontConfigController extends Controller
{
    public function __invoke(CurrencyService $currency): JsonResponse
    {
        return response()->json([
            'currency' => [
                'aed_to_syp' => (float) $currency->currentAedToSypRate(),
                'product_fee_aed' => (float) $currency->productFeeAed(),
                'accessory_fee_aed' => (float) $currency->accessoryFeeAed(),
                'label_syp' => 'ل.س',
            ],
            'payments' => [
                'methods' => config('payments.methods', []),
                'instructions' => config('payments.instructions', []),
                'icons' => config('payments.icons', []),
                'brand' => config('payments.brand', []),
                'accounts' => config('payments.accounts', []),
                'rules' => config('payments.rules', []),
                'no_receipt' => ['cash_on_delivery', 'store_credit'],
            ],
            'shipping' => [
                'methods' => config('shipping.methods', []),
                'gift_wrapping_fee' => (float) config('shipping.gift_wrapping_fee', 0),
            ],
            'auth' => [
                'google' => (bool) config('auth_social.google.enabled'),
                'apple' => (bool) config('auth_social.apple.enabled'),
            ],
            'store' => [
                'name' => 'وصلة',
                'maintenance_mode' => false,
            ],
        ]);
    }
}
