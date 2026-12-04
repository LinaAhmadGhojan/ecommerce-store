<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProcurementBatch;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Services\Baskets\BasketCalculator;
use App\Services\Baskets\SortingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** /api/v1/admin/baskets/{basket}/sorting — شاشة الفرز بالصور والطرود. */
class SortingController extends Controller
{
    public function __construct(private SortingService $sorting, private BasketCalculator $calculator) {}

    public function show(ProcurementBatch $basket): JsonResponse
    {
        $basket = $basket->fresh(['purchaseRequests.items', 'purchaseRequests.customer', 'purchaseRequests.payments']);
        $calc = $this->calculator->calculate($basket);

        $customers = $basket->purchaseRequests
            ->filter(fn (PurchaseRequest $pr) => isset($calc['customers'][$pr->id]))
            ->sortBy('id')->values()
            ->map(function (PurchaseRequest $pr, int $i) use ($calc) {
                $c = $calc['customers'][$pr->id];

                return [
                    'id' => $pr->id,
                    'seq' => $i + 1,
                    'name' => $pr->customer?->name,
                    'phone' => $pr->customer?->phone,
                    'pickup_location' => $pr->pickup_location,
                    'due_syp' => $c['due_syp'],
                    'paid_syp' => $c['paid_syp'],
                    'balance_syp' => $c['balance_syp'],
                    'deduct_syp' => $c['deduct_syp'],
                    'credit_syp' => $c['credit_syp'],
                    'parcel_code' => $pr->parcel_code,
                    'packed_at' => $pr->packed_at?->toIso8601String(),
                    'carrier' => $pr->carrier,
                    'waybill' => $pr->waybill,
                    'items' => $pr->items->map(fn (PurchaseRequestItem $it) => [
                        'id' => $it->id,
                        'image_url' => $it->image_path ? Storage::disk('public')->url($it->image_path) : null,
                        'quantity' => $it->quantity,
                        'price_syp' => $it->price_syp !== null ? (int) round((float) $it->price_syp) : null,
                        'sort_status' => $it->sort_status,
                        'sort_deduct_syp' => $it->sort_deduct_syp,
                    ])->values(),
                ];
            });

        return response()->json([
            'basket' => ['id' => $basket->id, 'title' => $basket->title, 'stage' => $basket->stage, 'is_open' => $basket->isOpen()],
            'progress' => $this->sorting->progress($basket),
            'statuses' => SortingService::STATUSES,
            'customers' => $customers,
        ]);
    }

    public function start(Request $request, ProcurementBatch $basket): JsonResponse
    {
        $moved = $this->sorting->start($basket, $request->user());

        return response()->json(['started' => $moved]);
    }

    public function mark(Request $request, ProcurementBatch $basket, PurchaseRequestItem $item): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:pending,found,missing,damaged'],
            'deduct_syp' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
        ]);
        $item = $this->sorting->mark($basket, $item, $data['status'], $data['deduct_syp'] ?? null, $request->user());

        return response()->json(['id' => $item->id, 'sort_status' => $item->sort_status, 'progress' => $this->sorting->progress($basket->fresh())]);
    }

    public function pack(Request $request, ProcurementBatch $basket, PurchaseRequest $purchaseRequest): JsonResponse
    {
        $data = $request->validate([
            'carrier' => ['nullable', 'string', 'max:60'],
            'waybill' => ['nullable', 'string', 'max:80'],
        ]);
        $pr = $this->sorting->pack($basket, $purchaseRequest, $request->user(), $data['carrier'] ?? null, $data['waybill'] ?? null);

        return response()->json(['parcel_code' => $pr->parcel_code, 'packed_at' => $pr->packed_at?->toIso8601String()]);
    }

    public function unpack(ProcurementBatch $basket, PurchaseRequest $purchaseRequest): JsonResponse
    {
        $this->sorting->unpack($basket, $purchaseRequest);

        return response()->json(['ok' => true]);
    }
}
