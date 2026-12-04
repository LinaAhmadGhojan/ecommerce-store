<?php

namespace App\Services\Baskets;

use App\Models\ProcurementBatch;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\PurchaseRequestPayment;

/**
 * كل أرقام السلة في مكان واحد (SRS 4.6). لا يُطلب من المستخدم إدخال أي رقم يمكن حسابه.
 *
 * قرار وصلة: سعر القطعة للزبونة يُدخل بالليرة مباشرة (price_syp) كما اتُّفق معها — بلا تحويل.
 * الدرهم (price_aed) اختياري: تكلفة الشراء من شي إن فقط.
 *
 *   مبلغ الزبونة        = مجموع (سعر القطعة بالليرة × الكمية)
 *   الباقي              = مبلغها − دفعاتها المؤكدة (لا يقل عن صفر)
 *   الشحن بالدرهم       = الكراتين × سعر الكرتون
 *   طلبية شي إن (د.إ)   = تكلفة القطع بالدرهم + الشحن
 *   التكلفة بالليرة     = طلبية شي إن × سعر الصرف المثبّت
 *   ربح وصلة            = المطلوب من الزبائن − التكلفة (يظهر فقط إن أُدخلت تكلفة كل القطع)
 *
 * السعر اختياري: قطعة بلا سعر تُحسب 0 وتُعدّ «بلا سعر» (unpriced_items) حتى تُسعَّر من اللوحة.
 * وإن كان للزبونة «مبلغ كلي متفق عليه» (agreed_total_syp) فهو المطلوب منها، ولا تُعدّ قطعها بلا سعر.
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
        $costComplete = $items->every(fn (PurchaseRequestItem $i) => $i->price_aed !== null);
        // سعر طلبية شي إن الفعلي (يُدخل عند التسكير) يغلب مجموع تكلفة القطع
        $sheinTotal = $basket->shein_total_aed !== null ? (float) $basket->shein_total_aed : null;
        if ($sheinTotal !== null) {
            $goodsAed = round($sheinTotal, 2);
            $costComplete = true;
        }
        $shippingAed = round(((int) $basket->cartons_count) * (float) $basket->carton_fee_aed, 2);
        $sharePerPiece = $pieces > 0 ? $shippingAed / $pieces : 0.0;

        $customers = [];
        $dueTotal = $paidTotal = $balanceTotal = $deductTotal = $creditTotal = 0;
        $withoutDeposit = 0;
        $depositPercent = app(\App\Services\Admin\PanelSettings::class)->depositPercent();
        $unpriced = 0;

        foreach ($requests as $pr) {
            $lines = [];
            $customerAed = 0.0;
            $customerSyp = 0;
            $customerUnpriced = 0;

            foreach ($pr->items as $item) {
                $hasCost = $item->price_aed !== null;
                $unitAed = $hasCost ? (float) $item->price_aed + $sharePerPiece : null;
                // قطعة بلا سعر بعد = 0 (تُعدّ «بلا سعر» وتُسعَّر لاحقاً من اللوحة)
                $unitSyp = $item->price_syp !== null ? (int) round((float) $item->price_syp) : 0;
                if ($item->price_syp === null && $pr->agreed_total_syp === null) {
                    $unpriced += $item->quantity;
                    $customerUnpriced += $item->quantity;
                }
                $lineSyp = $unitSyp * $item->quantity;

                $customerAed += ($unitAed ?? 0) * $item->quantity;
                $customerSyp += $lineSyp;

                $lines[$item->id] = [
                    'shipping_share_aed' => round($sharePerPiece, 4),
                    'unit_aed' => $unitAed !== null ? round($unitAed, 2) : null,
                    'unit_syp' => $unitSyp,
                    'line_aed' => $unitAed !== null ? round($unitAed * $item->quantity, 2) : null,
                    'line_syp' => $lineSyp,
                ];
            }

            // مبلغ كلي متفق عليه للزبونة يغلب مجموع أسعار القطع (هكذا يعمل فريق وصلة: «السعر 122 الف»)
            if ($pr->agreed_total_syp !== null) {
                $customerSyp = (int) round((float) $pr->agreed_total_syp);
            }

            // الفرز: قطع ناقصة أو تالفة بتنخصم من مبلغها (PRC-07)
            $deduct = (int) $pr->items->whereIn('sort_status', ['missing', 'damaged'])->sum('sort_deduct_syp');
            $customerSyp = max($customerSyp - $deduct, 0);

            $paid = (int) round((float) $pr->payments->where('status', PurchaseRequestPayment::STATUS_CONFIRMED)->sum('amount_syp'));
            $pending = (int) round((float) $pr->payments->where('status', PurchaseRequestPayment::STATUS_SUBMITTED)->sum('amount_syp'));
            $balance = max($customerSyp - $paid, 0);
            $credit = max($paid - $customerSyp, 0);   // دفعت أكتر من مبلغها (بعد خصم الناقص) = إلها
            $deductTotal += $deduct;
            $creditTotal += $credit;

            $dueTotal += $customerSyp;
            $paidTotal += $paid;
            $balanceTotal += $balance;
            // عربون ناقص = دفعت أقل من النسبة المطلوبة (الإعدادات) من مبلغها
            $depositRequired = (int) ceil($customerSyp * $depositPercent / 100);
            if ($customerSyp > 0 && $paid < $depositRequired) {
                $withoutDeposit++;
            }

            $customers[$pr->id] = [
                'pieces' => (int) $pr->items->sum('quantity'),
                'total_aed' => round($customerAed, 2),
                'due_syp' => $customerSyp,
                'paid_syp' => $paid,
                'pending_syp' => $pending,
                'balance_syp' => $balance,
                'deduct_syp' => $deduct,
                'credit_syp' => $credit,
                'deposit_required_syp' => $depositRequired,
                'unpriced_items' => $customerUnpriced,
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
                'shein_total_aed' => $sheinTotal,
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
                'deduct_syp' => $deductTotal,
                'credit_syp' => $creditTotal,
                'cost_complete' => $costComplete,                  // هل أُدخلت تكلفة كل القطع بالدرهم؟
                'margin_syp' => $costComplete && $pieces > 0 ? $dueTotal - (int) round($totalAed * $rate) : null,
                'customers_without_deposit' => $withoutDeposit,   // دفعن أقل من نسبة العربون
                'deposit_percent' => $depositPercent,
                'unpriced_items' => $unpriced,                     // قطع بلا سعر بعد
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
}
