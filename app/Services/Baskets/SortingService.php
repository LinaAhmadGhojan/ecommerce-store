<?php

namespace App\Services\Baskets;

use App\Models\ProcurementBatch;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\ShipmentStage;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * الفرز بالصور (WH-02) والطرود (WH-03):
 * كل قطعة وصلت / ناقصة / تالفة، والناقص أو التالف يُخصم من مبلغ الزبونة (PRC-07).
 * لما تنفرز كل قطع الزبونة بتتغلّف بطرد إله رمز QR خاص.
 */
class SortingService
{
    public const STATUSES = [
        PurchaseRequestItem::SORT_PENDING => 'لسا',
        PurchaseRequestItem::SORT_FOUND => 'وصلت',
        PurchaseRequestItem::SORT_MISSING => 'ناقصة',
        PurchaseRequestItem::SORT_DAMAGED => 'تالفة',
    ];

    public function __construct(private BasketService $baskets, private BasketCalculator $calculator) {}

    /** فتح الفرز: السلة بتنتقل لمرحلة «بدء الفرز» (إذا لسا ما وصلتها) وبتتبلّغ الزبائن */
    public function start(ProcurementBatch $basket, User $by): bool
    {
        $this->assertClosed($basket);
        $sorting = ShipmentStage::active()->where('key', 'sorting')->first();
        $current = $basket->stage ? ShipmentStage::where('key', $basket->stage)->first() : null;
        if (! $sorting || ($current && $current->sort >= $sorting->sort)) {
            return false;
        }
        $this->baskets->advanceStage($basket, 'sorting', $by);

        return true;
    }

    public function mark(ProcurementBatch $basket, PurchaseRequestItem $item, string $status, ?int $deductSyp, User $by): PurchaseRequestItem
    {
        $this->assertClosed($basket);
        $pr = $item->purchaseRequest;
        if (! $pr || $pr->procurement_batch_id !== $basket->id) {
            abort(404);
        }
        if ($pr->packed_at) {
            throw ValidationException::withMessages(['item' => 'طرد هالزبونة تغلّف — ألغي التغليف أولاً لتعدّلي.']);
        }
        if (! array_key_exists($status, self::STATUSES)) {
            throw ValidationException::withMessages(['status' => 'حالة غير معروفة.']);
        }

        $lost = in_array($status, [PurchaseRequestItem::SORT_MISSING, PurchaseRequestItem::SORT_DAMAGED], true);
        // الخصم الافتراضي = سعر القطعة إذا معروف
        $deduct = $lost ? ($deductSyp ?? ($item->price_syp !== null ? (int) round((float) $item->price_syp * $item->quantity) : 0)) : null;

        $item->forceFill([
            'sort_status' => $status,
            'sort_deduct_syp' => $deduct,
            'sorted_at' => $status === PurchaseRequestItem::SORT_PENDING ? null : now(),
            'sorted_by' => $status === PurchaseRequestItem::SORT_PENDING ? null : $by->id,
        ])->save();

        $this->autoStart($basket, $by);

        return $item;
    }

    /** تغليف طرد الزبونة: كل قطعها لازم تكون منفرزة */
    public function pack(ProcurementBatch $basket, PurchaseRequest $pr, User $by, ?string $carrier = null, ?string $waybill = null): PurchaseRequest
    {
        $this->assertClosed($basket);
        if ($pr->procurement_batch_id !== $basket->id) {
            abort(404);
        }
        $left = $pr->items()->where('sort_status', PurchaseRequestItem::SORT_PENDING)->count();
        if ($left > 0) {
            throw ValidationException::withMessages(['pack' => "لسا في {$left} قطعة ما انفرزت."]);
        }

        $pr->forceFill([
            'parcel_code' => $pr->parcel_code ?? $this->newCode($basket, $pr),
            'packed_at' => now(),
            'packed_by' => $by->id,
            'carrier' => $carrier !== null ? (trim($carrier) ?: null) : $pr->carrier,
            'waybill' => $waybill !== null ? (trim($waybill) ?: null) : $pr->waybill,
        ])->save();

        return $pr;
    }

    public function unpack(ProcurementBatch $basket, PurchaseRequest $pr): PurchaseRequest
    {
        if ($pr->procurement_batch_id !== $basket->id) {
            abort(404);
        }
        $pr->forceFill(['packed_at' => null, 'packed_by' => null])->save();   // الرمز بيضل نفسه

        return $pr;
    }

    /** ملخص الفرز للسلة ولكل زبونة */
    public function progress(ProcurementBatch $basket): array
    {
        $basket->loadMissing('purchaseRequests.items');
        $items = $basket->purchaseRequests->flatMap->items;
        $count = fn (string $s) => (int) $items->where('sort_status', $s)->sum('quantity');

        $customers = $basket->purchaseRequests->map(fn (PurchaseRequest $pr) => [
            'id' => $pr->id,
            'pieces' => (int) $pr->items->sum('quantity'),
            'left' => (int) $pr->items->where('sort_status', PurchaseRequestItem::SORT_PENDING)->sum('quantity'),
            'packed' => $pr->packed_at !== null,
        ]);

        return [
            'pieces' => (int) $items->sum('quantity'),
            'found' => $count(PurchaseRequestItem::SORT_FOUND),
            'missing' => $count(PurchaseRequestItem::SORT_MISSING),
            'damaged' => $count(PurchaseRequestItem::SORT_DAMAGED),
            'left' => $count(PurchaseRequestItem::SORT_PENDING),
            'customers' => $customers->count(),
            'ready_to_pack' => $customers->where('left', 0)->where('packed', false)->count(),
            'packed' => $customers->where('packed', true)->count(),
        ];
    }

    /** أول قطعة بتنفرز بتفتح الفرز لحالها */
    private function autoStart(ProcurementBatch $basket, User $by): void
    {
        try {
            $this->start($basket->fresh(), $by);
        } catch (\Throwable) {
            // الفرز يكمل حتى لو ما قدرنا نحدّث المرحلة
        }
    }

    private function newCode(ProcurementBatch $basket, PurchaseRequest $pr): string
    {
        do {
            $code = 'W'.$basket->id.'-'.$pr->id.'-'.strtoupper(Str::random(4));
        } while (PurchaseRequest::where('parcel_code', $code)->exists());

        return $code;
    }

    private function assertClosed(ProcurementBatch $basket): void
    {
        if ($basket->isOpen()) {
            throw ValidationException::withMessages(['basket' => 'الفرز بيبلّش بعد ما تتسكّر السلة وتوصل الشحنة.']);
        }
    }
}
