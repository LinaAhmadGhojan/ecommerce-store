<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Admin\OrderListService;
use App\Services\Delivery\OrderDeliveryService;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/admin/delivery — لوحة التوصيل (D5): طلبات المتجر الجارية مقسّمة حسب المرحلة،
 * مع المندوب والمدينة والمبلغ المطلوب تحصيله، والخطوة التالية الأهم لكل طلب.
 */
class DeliveryBoardController extends Controller
{
    /** الأعمدة بالترتيب، والخطوة «الأساسية» التالية لكل عمود */
    private const COLUMNS = [
        'preparing' => ['label' => 'جاهزة للشحن', 'statuses' => ['pending', 'confirmed', 'preparing', 'assigned'], 'primary' => 'shipped'],
        'shipped' => ['label' => 'تم الشحن', 'statuses' => ['shipped', 'picked_up'], 'primary' => 'out_for_delivery'],
        'out_for_delivery' => ['label' => 'مع المندوب', 'statuses' => ['out_for_delivery'], 'primary' => 'delivered'],
        'failed_delivery' => ['label' => 'تعذّر التسليم', 'statuses' => ['failed_delivery'], 'primary' => 'out_for_delivery'],
    ];

    public function __invoke(OrderDeliveryService $delivery, OrderListService $list): JsonResponse
    {
        $all = collect(self::COLUMNS)->pluck('statuses')->flatten()->all();

        $orders = Order::query()
            ->with(['user:id,name,phone', 'driver:id,name,phone', 'payment', 'shippingAddress'])
            ->whereIn('status', $all)
            ->orderBy('updated_at')       // الأقدم أولاً: الأحق بالمتابعة
            ->limit(500)
            ->get();

        $now = now();
        $columns = [];
        foreach (self::COLUMNS as $key => $col) {
            $rows = $orders->whereIn('status', $col['statuses'])->values();

            $columns[] = [
                'key' => $key,
                'label' => $col['label'],
                'count' => $rows->count(),
                'orders' => $rows->map(function (Order $o) use ($delivery, $list, $col, $now) {
                    $next = $delivery->allowedNext($o->status);
                    $primary = in_array($col['primary'], $next, true) ? $col['primary'] : null;
                    $unpaid = $o->payment && ! in_array($o->payment->status, ['paid', 'refunded'], true);

                    return [
                        'id' => $o->id,
                        'reference' => '#'.$o->id,
                        'status' => $o->status,
                        'status_label' => $delivery->statusLabel($o->status),
                        'is_late' => $list->isLate('store', $o->status, $o->updated_at?->toDateTimeString(), $now),
                        'customer' => ['name' => $o->user?->name, 'phone' => $o->user?->phone],
                        'city' => $o->shippingAddress?->city ?: $o->shippingAddress?->state,
                        'driver' => $o->driver ? ['id' => $o->driver->id, 'name' => $o->driver->name, 'phone' => $o->driver->phone] : null,
                        'tracking_number' => $o->tracking_number,
                        'total_syp' => (int) round((float) $o->total),
                        'collect_syp' => $unpaid ? (int) round((float) $o->payment->amount) : 0,
                        'failure_reason' => $o->failure_reason ? (OrderDeliveryService::FAILURE_REASONS[$o->failure_reason] ?? $o->failure_reason) : null,
                        'primary' => $primary ? ['status' => $primary, 'label' => $delivery->statusLabel($primary)] : null,
                        'updated_at' => $o->updated_at?->toIso8601String(),
                    ];
                })->values(),
            ];
        }

        return response()->json([
            'columns' => $columns,
            'totals' => [
                'active' => $orders->count(),
                'late' => collect($columns)->sum(fn ($c) => collect($c['orders'])->where('is_late', true)->count()),
                'to_collect_syp' => collect($columns)->firstWhere('key', 'out_for_delivery')['orders']->sum('collect_syp'),
            ],
        ]);
    }
}
