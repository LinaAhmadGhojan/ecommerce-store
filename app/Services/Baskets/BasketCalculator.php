<?php

namespace App\Services\Baskets;

use App\Models\ProcurementBatch;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\PurchaseRequestPayment;

/**
 * كل أرقام السلة في مكان واحد (SRS 4.6). لا يُطلب من المستخدم إدخال أي رقم يمكن حسابه.
 *
 *   الشحن بالدرهم        = الكراتين × سعر الكرتون
 *   نصيب القطعة          = الشحن ÷ عدد القطع
 *   سعر القطعة للزبونة   = (سعرها بالدرهم + نصيبها من الشحن) × سعر الصرف المثبّت + رسم وصلة (قطعة/إكسسوار)
 *   مبلغ الزبونة         = مجموع قطعها × الكمية
 *   الباقي               = مبلغها − دفعاتها المؤكدة (لا يقل عن صفر)
 */
class BasketCalculator
{
    /**
     * @return array{summary: array, customers: list<array>}
     */
    public function calculate(ProcurementBatch $basket): array
    {
        $basket->loadMissing(['purchaseRequests.items', 'purchaseRequests.customer', 'purchaseRequests.payments']);

        $rate = (float) $basket->exchange_rate;
        $requests = $basket->purchaseRequests->whereNotIn('status', [PurchaseRequest::STATUS_CANCELLED, PurchaseRequest::STATUS_REJECTED]);
        $items = $requests->flatMap->items;

        $pieces = (int) $items->sum('quantity');
        $goodsAed = round((float) $items->sum(fn (PurchaseRequestItem $i) => (float) $i->price_aed * $i->quantity), 2);
        $shippingAed = round(((int) $basket->cartons_count) * (float) $basket->carton_fee_aed, 2);
        $sharePerPiece = $pieces > 0 ? $shippingAed / $pieces : 0.0;

        $customers = [];
        $dueTotal = $paidTotal = $balanceTotal = 0;
        $withoutDeposit = 0;

        foreach ($requests as $pr) {
            $lines = [];
            $customerAed = 0.0;
            $customerSyp = 0;

            foreach ($pr->items as $item) {
                $unitAed = (float) $item->price_aed + $sharePerPiece;
                $unitSyp = (int) round($unitAed * $rate + $this->feeFor($basket, $item->kind));
                $lineSyp = $unitSyp * $item->quantity;

                $customerAed += $unitAed * $item->quantity;
                $customerSyp += $lineSyp;

                $lines[$item->id] = [
                    'shipping_share_aed' => round($sharePerPiece, 4),
                    'unit_aed' => round($unitAed, 2),
                    'unit_syp' => $unitSyp,
                    'line_aed' => round($unitAed * $item->quantity, 2),
                    'line_syp' => $lineSyp,
                ];
            }

            $paid = (int) round((float) $pr->payments->where('status', PurchaseRequestPayment::STATUS_CONFIRMED)->sum('amount_syp'));
            $pending = (int) round((float) $pr->payments->where('status', PurchaseRequestPayment::STATUS_SUBMITTED)->sum('amount_syp'));
            $balance = max($customerSyp - $paid, 0);

            $dueTotal += $customerSyp;
            $paidTotal += $paid;
            $balanceTotal += $balance;
            if ($paid === 0 && $customerSyp > 0) {
                $withoutDeposit++;
            }

            $customers[$pr->id] = [
                'pieces' => (int) $pr->items->sum('quantity'),
                'total_aed' => round($customerAed, 2),
                'due_syp' => $customerSyp,
                'paid_syp' => $paid,
                'pending_syp' => $pending,
                'balance_syp' => $balance,
                'lines' => $lines,
            ];
        }

        $totalAed = round($goodsAed + $shippingAed, 2);
        [$minPer, $maxPer] = array_pad(config('panel.baskets.pieces_per_carton', [75, 100]), 2, 100);

        return [
            'summary' => [
                'customers' => count($customers),
                'pieces' => $pieces,
                'goods_aed' => $goodsAed,
                'cartons_count' => $basket->cartons_count,
                'carton_fee_aed' => (float) $basket->carton_fee_aed,
                'suggested_cartons' => $pieces > 0
                    ? ['min' => (int) ceil($pieces / max($minPer, $maxPer)), 'max' => (int) ceil($pieces / min($minPer, $maxPer))]
                    : null,
                'shipping_aed' => $shippingAed,
                'shipping_share_aed' => round($sharePerPiece, 2),
                'total_aed' => $totalAed,
                'cost_syp' => (int) round($totalAed * $rate),     // ما تدفعه وصلة
                'due_syp' => $dueTotal,                            // المطلوب من الزبائن
                'paid_syp' => $paidTotal,
                'balance_syp' => $balanceTotal,
                'margin_syp' => $dueTotal - (int) round($totalAed * $rate),
                'customers_without_deposit' => $withoutDeposit,
            ],
            'customers' => $customers,
        ];
    }

    /**
     * يكتب الأرقام المحسوبة في القطع وطلبات الزبائن، حتى تراها بقية أجزاء النظام
     * (الرئيسية، تطبيق الزبونة) بدون إعادة حساب.
     */
    public function apply(ProcurementBatch $basket): array
    {
        $result = $this->calculate($basket);

        foreach ($basket->purchaseRequests as $pr) {
            $c = $result['customers'][$pr->id] ?? null;
            if (! $c) {
                continue;
            }

            foreach ($pr->items as $item) {
                $line = $c['lines'][$item->id];
                $item->forceFill([
                    'shipping_share_aed' => $line['shipping_share_aed'],
                    'source_price' => $item->price_aed,
                    'shipping_fee' => round($line['shipping_share_aed'] * $item->quantity, 2),
                    'final_price' => $line['line_aed'],
                    'final_price_syp' => $line['line_syp'],
                ])->saveQuietly();
            }

            $pr->forceFill([
                'final_price' => $c['total_aed'],
                'final_price_syp' => $c['due_syp'],
                'exchange_rate' => $basket->exchange_rate,
            ])->saveQuietly();
        }

        $basket->forceFill(['total_aed' => $result['summary']['total_aed']])->saveQuietly();

        return $result;
    }

    private function feeFor(ProcurementBatch $basket, ?string $kind): float
    {
        return $kind === PurchaseRequestItem::KIND_ACCESSORY
            ? (float) $basket->accessory_fee_syp
            : (float) $basket->product_fee_syp;
    }
}
