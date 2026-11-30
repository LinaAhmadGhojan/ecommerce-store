<?php

namespace App\Services\Admin;

use App\Models\ExpressErrandRequest;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ProcurementBatch;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestPayment;
use App\Models\User;
use App\Services\Delivery\OrderDeliveryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * أرقام الرئيسية في لوحة الإدارة (D3.1).
 * الأرقام الخام تُحفظ دقيقة واحدة، ثم يُقصّ منها ما لا يملك المستخدم صلاحيته.
 */
class OverviewService
{
    /** حالات طلب الرابط التي وافقت عليها الزبونة ولم تنتهِ — عليها مبلغ مستحق */
    private const ACTIVE_LINK_STATUSES = [
        PurchaseRequest::STATUS_CUSTOMER_APPROVED,
        PurchaseRequest::STATUS_PAID,
        PurchaseRequest::STATUS_PURCHASING,
        PurchaseRequest::STATUS_PURCHASED,
        PurchaseRequest::STATUS_RECEIVED,
    ];

    private const EXPRESS_LABELS = [
        ExpressErrandRequest::STATUS_PENDING => 'جديد',
        ExpressErrandRequest::STATUS_ACCEPTED => 'مقبول',
        ExpressErrandRequest::STATUS_SHOPPING => 'قيد الشراء',
        ExpressErrandRequest::STATUS_DELIVERED => 'تم التسليم',
        ExpressErrandRequest::STATUS_CANCELLED => 'ملغي',
    ];

    public const CACHE_KEY = 'admin:overview:v1';

    public function forUser(User $user): array
    {
        $raw = Cache::remember(self::CACHE_KEY, config('panel.overview_cache_seconds', 60), fn () => $this->compute());

        $canOrders = $user->hasPanelPermission('orders.manage');
        $canExpress = $user->hasPanelPermission('express.manage');
        $canPayments = $user->hasPanelPermission('payments.manage');
        $canBaskets = $user->hasPanelPermission('baskets.manage');

        return [
            'stats' => [
                'orders_today' => $canOrders || $canExpress ? $raw['stats']['orders_today'] : null,
                'open_baskets' => $canBaskets ? $raw['stats']['open_baskets'] : null,
                'customer_balance_syp' => $canPayments ? $raw['stats']['customer_balance_syp'] : null,
                'late' => $canOrders || $canExpress ? $raw['stats']['late'] : null,
            ],
            'todo' => collect($raw['todo'])
                ->filter(fn (array $item) => $item['count'] > 0 && $user->hasPanelPermission($item['permission']))
                ->map(fn (array $item) => collect($item)->except('permission')->all())
                ->values()
                ->all(),
            'recent' => array_values(array_filter(
                $raw['recent'],
                fn (array $row) => $row['type'] === 'express' ? $canExpress : $canOrders,
            )),
            'generated_at' => $raw['generated_at'],
        ];
    }

    public function compute(): array
    {
        $now = now();
        $todayStart = $now->copy()->startOfDay();

        $storeToday = Order::where('created_at', '>=', $todayStart)->where('status', '!=', 'cancelled')->count();
        $linksToday = PurchaseRequest::where('created_at', '>=', $todayStart)
            ->whereNotIn('status', [PurchaseRequest::STATUS_CANCELLED, PurchaseRequest::STATUS_REJECTED])->count();
        $expressToday = ExpressErrandRequest::where('created_at', '>=', $todayStart)
            ->where('status', '!=', ExpressErrandRequest::STATUS_CANCELLED)->count();

        $late = [
            'store' => $this->lateCount(Order::query(), 'store', $now),
            'links' => $this->lateCount(PurchaseRequest::query(), 'links', $now),
            'express' => $this->lateCount(ExpressErrandRequest::query(), 'express', $now),
        ];

        $balance = $this->customerBalanceSyp();

        $linksToPrice = PurchaseRequest::whereIn('status', [PurchaseRequest::STATUS_PENDING, PurchaseRequest::STATUS_UNDER_REVIEW])->count();
        $paymentsToConfirm = PurchaseRequestPayment::where('status', PurchaseRequestPayment::STATUS_SUBMITTED)->count()
            + Payment::where('status', 'pending')->whereNotNull('receipt_path')
                ->whereHas('order', fn (Builder $q) => $q->where('status', '!=', 'cancelled'))->count();
        $newStore = Order::where('status', 'pending')->count();
        $newExpress = ExpressErrandRequest::where('status', ExpressErrandRequest::STATUS_PENDING)->count();
        $basketsOverdue = ProcurementBatch::where('status', ProcurementBatch::STATUS_OPEN)
            ->whereNotNull('ends_at')->whereDate('ends_at', '<', $now->toDateString())->count();

        return [
            'stats' => [
                'orders_today' => [
                    'total' => $storeToday + $linksToday + $expressToday,
                    'store' => $storeToday,
                    'links' => $linksToday,
                    'express' => $expressToday,
                ],
                'open_baskets' => ProcurementBatch::where('status', ProcurementBatch::STATUS_OPEN)->count(),
                'customer_balance_syp' => $balance,
                'late' => ['total' => array_sum($late)] + $late,
            ],
            'todo' => [
                ['key' => 'links_to_price', 'label' => 'روابط جديدة تحتاج تسعير', 'count' => $linksToPrice, 'href' => '/orders?type=links&status=new', 'permission' => 'orders.manage'],
                ['key' => 'payments_to_confirm', 'label' => 'دفعات بانتظار التأكيد', 'count' => $paymentsToConfirm, 'href' => '/payments?status=submitted', 'permission' => 'payments.manage'],
                ['key' => 'new_store_orders', 'label' => 'طلبات متجر بانتظار التأكيد', 'count' => $newStore, 'href' => '/orders?type=store&status=pending', 'permission' => 'orders.manage'],
                ['key' => 'new_express', 'label' => 'طلبات إكسبرس جديدة', 'count' => $newExpress, 'href' => '/orders?type=express&status=pending', 'permission' => 'express.manage'],
                ['key' => 'late', 'label' => 'طلبات متأخرة', 'count' => $late['store'] + $late['links'], 'href' => '/orders?late=1', 'permission' => 'orders.manage'],
                ['key' => 'late_express', 'label' => 'إكسبرس متأخر', 'count' => $late['express'], 'href' => '/orders?type=express&late=1', 'permission' => 'express.manage'],
                ['key' => 'baskets_overdue', 'label' => 'سلال انتهى موعدها ولم تُسكَّر', 'count' => $basketsOverdue, 'href' => '/baskets?status=open', 'permission' => 'baskets.manage'],
            ],
            'recent' => $this->recent(8),
            'generated_at' => $now->toIso8601String(),
        ];
    }

    /** طلبات بقيت في نفس الحالة أكثر من الحد المضبوط في config/panel.php */
    private function lateCount(Builder $query, string $kind, Carbon $now): int
    {
        $limits = config("panel.late_after_hours.$kind", []);
        if ($limits === []) {
            return 0;
        }

        return $query->where(function (Builder $q) use ($limits, $now) {
            foreach ($limits as $status => $hours) {
                $q->orWhere(fn (Builder $w) => $w->where('status', $status)->where('updated_at', '<', $now->copy()->subHours($hours)));
            }
        })->count();
    }

    /**
     * الباقي على الزبائن بالليرة:
     *  - طلبات الروابط الموافَق عليها: السعر النهائي − الدفعات المؤكدة (لا يقل عن صفر لكل طلب)
     *  - طلبات المتجر غير الملغاة: مبلغ الدفعة غير المدفوعة
     */
    private function customerBalanceSyp(): int
    {
        $confirmed = PurchaseRequestPayment::query()
            ->select('purchase_request_id', DB::raw('SUM(amount_syp) as paid'))
            ->where('status', PurchaseRequestPayment::STATUS_CONFIRMED)
            ->groupBy('purchase_request_id');

        $links = (float) DB::query()
            ->fromSub(
                PurchaseRequest::query()
                    ->leftJoinSub($confirmed, 'p', 'p.purchase_request_id', '=', 'purchase_requests.id')
                    ->whereIn('purchase_requests.status', self::ACTIVE_LINK_STATUSES)
                    ->whereNotNull('purchase_requests.final_price_syp')
                    ->selectRaw('GREATEST(purchase_requests.final_price_syp - COALESCE(p.paid, 0), 0) as due'),
                'dues',
            )
            ->sum('due');

        $store = (float) Payment::query()
            ->whereIn('status', ['pending', 'failed'])
            ->whereHas('order', fn (Builder $q) => $q->whereNotIn('status', ['cancelled', 'returned']))
            ->sum('amount');

        return (int) round($links + $store);
    }

    /** آخر الطلبات من المصادر الثلاثة معاً */
    private function recent(int $limit): array
    {
        $store = Order::with('user:id,name')->latest('id')->limit($limit)->get()->map(fn (Order $o) => [
            'type' => 'store',
            'type_label' => 'متجر',
            'id' => $o->id,
            'reference' => '#'.$o->id,
            'customer' => $o->user?->name,
            'amount_syp' => $o->total !== null ? (int) round((float) $o->total) : null,
            'status' => $o->status,
            'status_label' => OrderDeliveryService::STATUSES[$o->status] ?? $o->status,
            'created_at' => $o->created_at?->toIso8601String(),
        ]);

        $links = PurchaseRequest::with('customer:id,name')->latest('id')->limit($limit)->get()->map(fn (PurchaseRequest $pr) => [
            'type' => 'links',
            'type_label' => 'رابط',
            'id' => $pr->id,
            'reference' => 'R-'.$pr->id,
            'customer' => $pr->customer?->name,
            'amount_syp' => $pr->final_price_syp !== null ? (int) round((float) $pr->final_price_syp) : null,
            'status' => $pr->status,
            'status_label' => $pr->statusLabel(),
            'created_at' => $pr->created_at?->toIso8601String(),
        ]);

        $express = ExpressErrandRequest::with('user:id,name')->latest('id')->limit($limit)->get()->map(fn (ExpressErrandRequest $e) => [
            'type' => 'express',
            'type_label' => 'إكسبرس',
            'id' => $e->id,
            'reference' => $e->reference ?: 'E-'.$e->id,
            'customer' => $e->user?->name,
            'amount_syp' => $e->quote_total_syp !== null ? (int) round((float) $e->quote_total_syp) : null,
            'status' => $e->status,
            'status_label' => self::EXPRESS_LABELS[$e->status] ?? $e->status,
            'created_at' => $e->created_at?->toIso8601String(),
        ]);

        return $store->concat($links)->concat($express)
            ->sortByDesc('created_at')
            ->take($limit)
            ->values()
            ->all();
    }
}
