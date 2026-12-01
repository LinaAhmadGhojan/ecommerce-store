<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExpressErrandRequest;
use App\Models\Order;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Notifications\ExpressStatusNotification;
use App\Services\Admin\OrderListService;
use App\Services\Admin\OverviewService;
use App\Services\Delivery\OrderDeliveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** /api/v1/admin/orders — كل الطلبات في مكان واحد (D5). */
class OrderController extends Controller
{
    public function __construct(
        private OrderListService $list,
        private OrderDeliveryService $delivery,
    ) {
    }

    /** الأنواع التي يراها المستخدم حسب صلاحياته */
    private function allowedTypes(User $user): array
    {
        return array_values(array_filter([
            $user->hasPanelPermission('orders.manage') ? 'store' : null,
            $user->hasPanelPermission('orders.manage') ? 'links' : null,
            $user->hasPanelPermission('express.manage') ? 'express' : null,
        ]));
    }

    private function authorizeType(Request $request, string $type): void
    {
        abort_unless(in_array($type, $this->allowedTypes($request->user()), true), 403, 'ليس لديك صلاحية لهذا النوع من الطلبات.');
    }

    public function index(Request $request): JsonResponse
    {
        $types = $this->allowedTypes($request->user());
        abort_if($types === [], 403, 'ليس لديك صلاحية الطلبات.');

        $data = $request->validate([
            'type' => ['nullable', Rule::in(['store', 'links', 'express'])],
            'status' => ['nullable', 'string', 'max:30'],
            'late' => ['nullable', 'boolean'],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);

        $page = $this->list->paginate($types, $data);

        return response()->json([
            'data' => $page->items(),
            'meta' => [
                'page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
                'per_page' => $page->perPage(),
            ],
            'types' => collect($types)->map(fn ($t) => ['key' => $t, 'label' => OrderListService::TYPE_LABELS[$t]])->values(),
        ]);
    }

    // ── تفاصيل ───────────────────────────────────────

    public function show(Request $request, string $type, int $id): JsonResponse
    {
        $this->authorizeType($request, $type);

        return response()->json(match ($type) {
            'store' => $this->storeDetail(Order::findOrFail($id)),
            'links' => $this->linkDetail(PurchaseRequest::findOrFail($id)),
            'express' => $this->expressDetail(ExpressErrandRequest::findOrFail($id)),
            default => abort(404),
        });
    }

    private function storeDetail(Order $order): array
    {
        $order->load(['user', 'items.product', 'items.variant', 'payment', 'driver', 'shippingAddress', 'deliveryEvents.actor']);
        $eta = $this->delivery->estimatedDelivery($order);

        return [
            'type' => 'store',
            'order' => [
                'id' => $order->id,
                'reference' => '#'.$order->id,
                'status' => $order->status,
                'status_label' => $this->delivery->statusLabel($order->status),
                'is_late' => $this->list->isLate('store', $order->status, $order->updated_at?->toDateTimeString(), now()),
                'tracking_number' => $order->tracking_number,
                'subtotal_syp' => (int) round((float) $order->subtotal),
                'shipping_syp' => (int) round((float) $order->shipping_cost),
                'discount_syp' => (int) round((float) $order->discount_amount),
                'total_syp' => (int) round((float) $order->total),
                'shipping_method' => $eta['shipping_method_label'] ?? null,
                'eta_label' => $eta['eta_label'] ?? null,
                'customer_notes' => $order->customer_notes,
                'failure_reason' => $order->failure_reason ? (OrderDeliveryService::FAILURE_REASONS[$order->failure_reason] ?? $order->failure_reason) : null,
                'created_at' => ($order->placed_at ?? $order->created_at)?->toIso8601String(),
            ],
            'customer' => $this->customer($order->user),
            'address' => $order->shippingAddress ? collect($order->shippingAddress->only([
                'recipient_name', 'phone', 'country', 'city', 'state', 'street_address', 'courier_notes',
            ]))->filter()->all() : null,
            'items' => $order->items->map(fn ($i) => [
                'name' => $i->product_name ?: ($i->product?->name ?? 'منتج'),
                'variant' => $i->metadata['variant'] ?? null,
                'image_url' => $this->imageUrl($i->metadata['image'] ?? null),
                'quantity' => (int) $i->quantity,
                'unit_syp' => (int) round((float) $i->unit_price),
                'line_syp' => (int) round((float) $i->line_total),
            ])->values(),
            'payment' => $order->payment ? [
                'method' => $order->payment->payment_method,
                'status' => $order->payment->status,
                'amount_syp' => (int) round((float) $order->payment->amount),
                'receipt_url' => $this->imageUrl($order->payment->receipt_path),
            ] : null,
            'driver' => $order->driver ? ['id' => $order->driver->id, 'name' => $order->driver->name, 'phone' => $order->driver->phone] : null,
            'next' => collect($this->delivery->allowedNext($order->status))
                ->map(fn ($s) => ['status' => $s, 'label' => $this->delivery->statusLabel($s)])->values(),
            'failure_reasons' => collect(OrderDeliveryService::FAILURE_REASONS)->map(fn ($l, $k) => ['key' => $k, 'label' => $l])->values(),
            'timeline' => $order->deliveryEvents->sortBy('created_at')->map(fn ($e) => [
                'status' => $e->status,
                'title' => $e->title,
                'note' => $e->note,
                'by' => $e->actor?->name,
                'internal' => ($e->meta['customer_visible'] ?? true) === false,
                'at' => $e->created_at?->toIso8601String(),
            ])->values(),
        ];
    }

    private function linkDetail(PurchaseRequest $pr): array
    {
        $pr->load(['customer', 'items', 'payments', 'platform', 'procurementBatch']);
        $paid = (int) round((float) $pr->payments->where('status', 'confirmed')->sum('amount_syp'));
        $due = (int) round((float) $pr->final_price_syp);

        return [
            'type' => 'links',
            'order' => [
                'id' => $pr->id,
                'reference' => 'R-'.$pr->id,
                'status' => $pr->status,
                'status_label' => $pr->statusLabel(),
                'is_late' => $this->list->isLate('links', $pr->status, $pr->updated_at?->toDateTimeString(), now()),
                'url' => $pr->url,
                'platform' => $pr->platform?->name,
                'total_syp' => $due,
                'paid_syp' => $paid,
                'balance_syp' => max($due - $paid, 0),
                'customer_notes' => $pr->customer_notes,
                'admin_notes' => $pr->admin_notes,
                'created_at' => $pr->created_at?->toIso8601String(),
            ],
            'basket' => $pr->procurementBatch ? [
                'id' => $pr->procurementBatch->id,
                'title' => $pr->procurementBatch->title,
                'status_label' => $pr->procurementBatch->statusLabel(),
                'eta_from' => $pr->procurementBatch->eta_from?->toDateString(),
                'eta_to' => $pr->procurementBatch->eta_to?->toDateString(),
            ] : null,
            'customer' => $this->customer($pr->customer),
            'items' => $pr->items->map(fn ($i) => [
                'name' => $i->product_name,
                'variant' => $i->size,
                'image_url' => $this->imageUrl($i->image_path),
                'quantity' => (int) $i->quantity,
                'unit_syp' => $i->price_syp !== null ? (int) round((float) $i->price_syp) : null,
                'line_syp' => $i->final_price_syp !== null ? (int) round((float) $i->final_price_syp) : null,
            ])->values(),
            'payments' => $pr->payments->sortByDesc('id')->map(fn ($p) => [
                'amount_syp' => (int) round((float) $p->amount_syp),
                'method' => $p->method,
                'status' => $p->status,
                'at' => ($p->confirmed_at ?? $p->created_at)?->toIso8601String(),
            ])->values(),
            'next' => [],
        ];
    }

    private function expressDetail(ExpressErrandRequest $e): array
    {
        $e->load('user');
        $quote = is_array($e->quote_breakdown) ? $e->quote_breakdown : [];

        return [
            'type' => 'express',
            'order' => [
                'id' => $e->id,
                'reference' => $e->reference ?: 'E-'.$e->id,
                'status' => $e->status,
                'status_label' => ExpressErrandRequest::STATUS_LABELS[$e->status] ?? $e->status,
                'is_late' => $this->list->isLate('express', $e->status, $e->updated_at?->toDateTimeString(), now()),
                'service_type' => ExpressErrandRequest::SERVICE_LABELS[$e->service_type] ?? $e->service_type,
                'category' => $e->category ? (ExpressErrandRequest::CATEGORY_LABELS[$e->category] ?? $e->category) : null,
                'store_name' => $e->store_name ?: (in_array($e->store_preference, [null, '', 'any'], true) ? null : $e->store_preference),
                'origin' => trim(($e->origin_governorate ?? '').' '.($e->origin_details ?? '')) ?: null,
                'destination' => $e->destination_governorate,
                'delivery_address' => $e->delivery_address,
                'contact_phone' => $e->contact_phone,
                'parcel' => trim(($e->parcel_description ?? '').' '.(['small' => '· صغير', 'medium' => '· متوسط', 'large' => '· كبير'][$e->parcel_size] ?? ($e->parcel_size ?? ''))) ?: null,
                'urgency' => $e->urgency ? (ExpressErrandRequest::URGENCY_LABELS[$e->urgency] ?? $e->urgency) : null,
                'carrier' => $quote['carrier_label'] ?? null,
                'budget_syp' => $e->budget_syp !== null ? (int) $e->budget_syp : null,
                'total_syp' => $e->quote_total_syp !== null ? (int) $e->quote_total_syp : null,
                'customer_notes' => $e->customer_note,
                'created_at' => $e->created_at?->toIso8601String(),
            ],
            'customer' => $this->customer($e->user),
            // أغراض المشوار: الكمية نص حر («1 كيلو»)، فتُعرض كما كتبتها الزبونة
            'items' => collect(is_array($e->items) ? $e->items : [])
                ->filter(fn ($i) => is_array($i) ? filled($i['name'] ?? $i['title'] ?? null) : filled($i))
                ->map(fn ($i) => [
                    'name' => is_array($i) ? (string) ($i['name'] ?? $i['title']) : (string) $i,
                    'variant' => is_array($i) ? (string) ($i['qty'] ?? $i['quantity'] ?? $i['notes'] ?? '') ?: null : null,
                    'image_url' => null,
                    'quantity' => null,
                    'unit_syp' => null,
                    'line_syp' => null,
                ])->values(),
            // تفصيل السعر كما حسبه النظام للزبونة (أجور المشوار/المسار/الحجم/الشحن)
            'quote' => [
                'lines' => collect($quote['lines'] ?? [])->map(fn ($l) => [
                    'label' => (string) ($l['label'] ?? ''),
                    'amount_syp' => (int) ($l['amount_syp'] ?? 0),
                ])->values(),
                'total_syp' => $e->quote_total_syp !== null ? (int) $e->quote_total_syp : null,
                'note' => $quote['disclaimer'] ?? null,
            ],
            'next' => collect(ExpressErrandRequest::TRANSITIONS[$e->status] ?? [])
                ->map(fn ($s) => ['status' => $s, 'label' => ExpressErrandRequest::STATUS_LABELS[$s]])->values(),
        ];
    }

    // ── إجراءات ──────────────────────────────────────

    /** تغيير حالة طلب متجر — فقط الانتقالات المسموحة في OrderDeliveryService */
    public function updateStoreStatus(Request $request, int $id): JsonResponse
    {
        $this->authorizeType($request, 'store');
        $order = Order::findOrFail($id);

        $data = $request->validate([
            'status' => ['required', 'string'],
            'note' => ['nullable', 'string', 'max:500'],
            'failure_reason' => ['required_if:status,failed_delivery', 'nullable', Rule::in(array_keys(OrderDeliveryService::FAILURE_REASONS))],
        ], ['failure_reason.required_if' => 'اختاري سبب تعذّر التسليم.']);

        $actor = $request->user();
        match ($data['status']) {
            'failed_delivery' => $this->delivery->markFailed($order, $data['failure_reason'], $data['note'] ?? null, $actor),
            // التسليم من اللوحة بلا رمز OTP (المديرة تؤكد يدوياً) — يُسجَّل باسمها في الخط الزمني
            'delivered' => $this->guardTransition($order, 'delivered') ?? $this->delivery->markDelivered($order, null, null, null, $actor, false),
            default => $this->delivery->transition($order, $data['status'], $actor, $data['note'] ?? null),
        };

        Cache::forget(OverviewService::CACHE_KEY);

        return response()->json($this->storeDetail($order->fresh()));
    }

    private function guardTransition(Order $order, string $to): null
    {
        if (! in_array($to, $this->delivery->allowedNext($order->status), true)) {
            throw ValidationException::withMessages([
                'status' => "لا يمكن الانتقال من «{$this->delivery->statusLabel($order->status)}» إلى «{$this->delivery->statusLabel($to)}».",
            ]);
        }

        return null;
    }

    public function assignDriver(Request $request, int $id): JsonResponse
    {
        $this->authorizeType($request, 'store');
        $order = Order::findOrFail($id);

        $data = $request->validate(['driver_id' => ['required', 'integer', 'exists:users,id']]);
        $driver = User::with('role')->findOrFail($data['driver_id']);
        if ($driver->role?->name !== 'driver' || ! $driver->is_active) {
            throw ValidationException::withMessages(['driver_id' => 'اختاري مندوباً فعّالاً.']);
        }

        $this->delivery->assignDriver($order, $driver, $request->user());

        return response()->json($this->storeDetail($order->fresh()));
    }

    public function drivers(Request $request): JsonResponse
    {
        $this->authorizeType($request, 'store');

        $drivers = User::query()
            ->whereHas('role', fn ($r) => $r->where('name', 'driver'))
            ->where('is_active', true)
            ->withCount(['driverOrders as active_orders' => fn ($q) => $q->whereNotIn('status', OrderListService::FINISHED['store'])])
            ->orderBy('name')
            ->get(['id', 'name', 'phone']);

        return response()->json(['data' => $drivers]);
    }

    public function updateExpressStatus(Request $request, int $id): JsonResponse
    {
        $this->authorizeType($request, 'express');
        $errand = ExpressErrandRequest::with('user')->findOrFail($id);

        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(ExpressErrandRequest::STATUS_LABELS))],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        if (! in_array($data['status'], ExpressErrandRequest::TRANSITIONS[$errand->status] ?? [], true)) {
            throw ValidationException::withMessages([
                'status' => 'لا يمكن الانتقال من «'.(ExpressErrandRequest::STATUS_LABELS[$errand->status] ?? $errand->status).'» إلى «'.ExpressErrandRequest::STATUS_LABELS[$data['status']].'».',
            ]);
        }

        DB::transaction(function () use ($errand, $data) {
            $errand->update(['status' => $data['status']]);
            $errand->user?->notify(new ExpressStatusNotification($errand->id, $errand->reference ?: 'E-'.$errand->id, $data['status'], $data['note'] ?? null));
        });

        Cache::forget(OverviewService::CACHE_KEY);

        return response()->json($this->expressDetail($errand->fresh()));
    }

    // ── مساعدات ───────────────────────────────────────

    private function customer(?User $u): ?array
    {
        return $u ? ['id' => $u->id, 'name' => $u->name, 'phone' => $u->phone, 'email' => str_ends_with((string) $u->email, '.invalid') ? null : $u->email] : null;
    }

    private function imageUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return str_starts_with($path, 'http') ? $path : Storage::disk('public')->url($path);
    }
}
