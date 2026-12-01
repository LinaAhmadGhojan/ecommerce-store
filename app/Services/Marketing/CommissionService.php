<?php

namespace App\Services\Marketing;

use App\Models\CommissionEntry;
use App\Models\Marketer;
use App\Models\Order;
use App\Models\ProcurementBatch;
use App\Models\PurchaseRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * عمولات المسوّقات (SRS 4.7).
 *
 *  - طلب سلة: «معلّقة» عند تسكير السلة ← «متاحة» عند مرحلة «جاهزة للتسليم».
 *  - طلب متجر: «متاحة» عند التسليم، و«ملغاة» إن أُلغي أو أُرجع.
 *  - العمولة على قيمة البضاعة (بلا رسوم التوصيل)، بنسبة المسوّقة لحظة الطلب.
 *  - الرصيد = العمولات المتاحة + التصحيحات − السحوبات. لا تعديل يدوي للرصيد.
 */
class CommissionService
{
    // ── إنشاء العمولات ───────────────────────────────

    /** تسكير السلة: عمولة معلّقة لكل زبونة لها مسوّقة */
    public function onBasketClosed(ProcurementBatch $basket): void
    {
        $basket->purchaseRequests()->with('customer.marketer')
            ->whereNotIn('status', [PurchaseRequest::STATUS_CANCELLED, PurchaseRequest::STATUS_REJECTED])
            ->get()
            ->each(fn (PurchaseRequest $pr) => $this->record('links', $pr->id, $pr->customer, (float) $pr->final_price_syp, CommissionEntry::STATUS_PENDING));
    }

    /** السلة صارت «جاهزة للتسليم»: عمولاتها المعلّقة تصير متاحة */
    public function onBasketReady(ProcurementBatch $basket): void
    {
        CommissionEntry::query()
            ->where('kind', CommissionEntry::KIND_COMMISSION)
            ->where('source_type', 'links')
            ->whereIn('source_id', $basket->purchaseRequests()->pluck('id'))
            ->where('status', CommissionEntry::STATUS_PENDING)
            ->get()
            ->each(fn (CommissionEntry $e) => $e->update(['status' => CommissionEntry::STATUS_AVAILABLE, 'available_at' => now()]));
    }

    /** تغيّر حالة طلب متجر */
    public function onStoreOrderStatus(Order $order, string $status): void
    {
        if ($status === 'delivered') {
            $order->loadMissing('user.marketer');
            $base = max((float) $order->subtotal - (float) $order->discount_amount, 0);
            $this->record('store', $order->id, $order->user, $base, CommissionEntry::STATUS_AVAILABLE);
        }

        if (in_array($status, ['cancelled', 'returned'], true)) {
            CommissionEntry::query()
                ->where('kind', CommissionEntry::KIND_COMMISSION)->where('source_type', 'store')->where('source_id', $order->id)
                ->whereIn('status', [CommissionEntry::STATUS_PENDING, CommissionEntry::STATUS_AVAILABLE])
                ->get()
                ->each(fn (CommissionEntry $e) => $e->update(['status' => CommissionEntry::STATUS_CANCELLED, 'note' => 'أُلغي الطلب أو أُرجع']));
        }
    }

    private function record(string $type, int $sourceId, ?User $customer, float $base, string $status): void
    {
        $marketer = $customer?->marketer;
        if (! $marketer || ! $marketer->is_active || $base <= 0) {
            return;
        }

        $amount = round($base * $marketer->commission_percent / 100);
        if ($amount <= 0) {
            return;
        }

        // عمولة واحدة لكل طلب (مفتاح فريد في القاعدة أيضاً)
        CommissionEntry::firstOrCreate(
            ['kind' => CommissionEntry::KIND_COMMISSION, 'source_type' => $type, 'source_id' => $sourceId],
            [
                'marketer_id' => $marketer->id,
                'status' => $status,
                'amount_syp' => $amount,
                'base_syp' => round($base),
                'percent' => $marketer->commission_percent,
                'customer_id' => $customer->id,
                'available_at' => $status === CommissionEntry::STATUS_AVAILABLE ? now() : null,
            ],
        );
    }

    // ── المحفظة ───────────────────────────────────────

    /** @return array{available_syp: int, pending_syp: int, paid_syp: int, earned_syp: int} */
    public function balance(Marketer $marketer): array
    {
        $rows = $marketer->entries()->selectRaw('kind, status, SUM(amount_syp) as s')->groupBy('kind', 'status')->get();
        $sum = fn (string $kind, ?string $status = null) => (int) round((float) $rows
            ->filter(fn ($r) => $r->kind === $kind && ($status === null || $r->status === $status))->sum('s'));

        $available = $sum(CommissionEntry::KIND_COMMISSION, CommissionEntry::STATUS_AVAILABLE)
            + $sum(CommissionEntry::KIND_ADJUSTMENT)
            + $sum(CommissionEntry::KIND_PAYOUT);   // السحوبات سالبة

        return [
            'available_syp' => $available,
            'pending_syp' => $sum(CommissionEntry::KIND_COMMISSION, CommissionEntry::STATUS_PENDING),
            'paid_syp' => -$sum(CommissionEntry::KIND_PAYOUT),
            'earned_syp' => $sum(CommissionEntry::KIND_COMMISSION, CommissionEntry::STATUS_AVAILABLE),
        ];
    }

    /** سحب: لا يتجاوز الرصيد المتاح، ويُسجّل بالطريقة والمرجع. */
    public function payout(Marketer $marketer, int $amount, string $method, ?string $reference, User $by): CommissionEntry
    {
        return DB::transaction(function () use ($marketer, $amount, $method, $reference, $by) {
            Marketer::whereKey($marketer->id)->lockForUpdate()->first();
            $available = $this->balance($marketer)['available_syp'];

            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount_syp' => 'المبلغ يجب أن يكون أكبر من صفر.']);
            }
            if ($amount > $available) {
                throw ValidationException::withMessages(['amount_syp' => 'المبلغ أكبر من الرصيد المتاح ('.number_format($available).' ل.س).']);
            }

            return $marketer->entries()->create([
                'kind' => CommissionEntry::KIND_PAYOUT,
                'status' => CommissionEntry::STATUS_POSTED,
                'amount_syp' => -$amount,
                'method' => $method,
                'reference' => $reference,
                'created_by' => $by->id,
            ]);
        });
    }

    /** تصحيح بسبب واسم من أدخله — الطريقة الوحيدة لتغيير الرصيد يدوياً. */
    public function adjust(Marketer $marketer, int $amount, string $reason, User $by): CommissionEntry
    {
        if ($amount === 0) {
            throw ValidationException::withMessages(['amount_syp' => 'التصحيح لا يكون صفراً.']);
        }
        if ($amount < 0 && -$amount > $this->balance($marketer)['available_syp']) {
            throw ValidationException::withMessages(['amount_syp' => 'الخصم أكبر من الرصيد المتاح.']);
        }

        return $marketer->entries()->create([
            'kind' => CommissionEntry::KIND_ADJUSTMENT,
            'status' => CommissionEntry::STATUS_POSTED,
            'amount_syp' => $amount,
            'note' => $reason,
            'created_by' => $by->id,
        ]);
    }
}
