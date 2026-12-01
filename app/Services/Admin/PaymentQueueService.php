<?php

namespace App\Services\Admin;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestPayment;
use App\Models\User;
use App\Notifications\PaymentReviewedNotification;
use App\Services\Delivery\OrderDeliveryService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * المدفوعات (D6.2): طابور واحد لدفعات الروابط/السلال (purchase_request_payments)
 * ودفعات طلبات المتجر (payments)، مع تأكيد/رفض وتقرير يومي.
 *
 * قاعدة مهمة: تأكيد عربون جزئي لا يجعل الطلب «مدفوعاً». طلب الرابط يصير «مدفوع» فقط إذا
 * غطّت الدفعات المؤكدة سعره كاملاً وكان بانتظار الدفع (وطلبات السلال لا تتغير حالتها).
 */
class PaymentQueueService
{
    public const KIND_LINK = 'link';

    public const KIND_STORE = 'store';

    /** حالات موحّدة للعرض */
    public const STATUS_LABELS = ['submitted' => 'بانتظار التأكيد', 'confirmed' => 'مؤكدة', 'rejected' => 'مرفوضة'];

    /**
     * @param  array{status?: string, date?: string, page?: int}  $filters
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $status = $filters['status'] ?? 'submitted';

        // دفعات الروابط والسلال
        $links = DB::table('purchase_request_payments as p')
            ->join('purchase_requests as r', 'r.id', '=', 'p.purchase_request_id')
            ->selectRaw("'link' as kind, p.id, p.purchase_request_id as order_id, CONCAT('R-', r.id) as reference,
                r.customer_id, r.procurement_batch_id as basket_id, p.amount_syp, p.method, p.status,
                p.receipt_path, p.customer_notes as note, p.admin_notes, p.created_at,
                COALESCE(p.confirmed_at, p.updated_at) as reviewed_at");

        // دفعات طلبات المتجر: «بانتظار التأكيد» = pending مع إيصال، «مؤكدة» = paid
        $store = DB::table('payments as p')
            ->join('orders as o', 'o.id', '=', 'p.order_id')
            ->selectRaw("'store' as kind, p.id, p.order_id, CONCAT('#', o.id) as reference,
                o.user_id as customer_id, NULL as basket_id, p.amount as amount_syp, p.payment_method as method,
                CASE WHEN p.status = 'paid' THEN 'confirmed' WHEN p.status IN ('failed', 'refunded') THEN 'rejected' ELSE 'submitted' END as status,
                p.receipt_path, NULL as note, NULL as admin_notes, COALESCE(p.receipt_uploaded_at, p.created_at) as created_at,
                COALESCE(p.paid_at, p.updated_at) as reviewed_at")
            ->where(fn ($w) => $w->where('p.status', '!=', 'pending')->orWhereNotNull('p.receipt_path'));

        $query = DB::query()->fromSub($links->unionAll($store), 'x')
            ->leftJoin('users as u', 'u.id', '=', 'x.customer_id')
            ->select('x.*', 'u.name as customer_name', 'u.phone as customer_phone');

        if ($status !== 'all') {
            $query->where('x.status', $status);
        }
        if (! empty($filters['date'])) {
            $query->whereDate($status === 'submitted' ? 'x.created_at' : 'x.reviewed_at', $filters['date']);
        }

        // الطابور: الأقدم أولاً (الأحق بالتأكيد) · غير ذلك: الأحدث أولاً
        $status === 'submitted' ? $query->orderBy('x.created_at') : $query->orderByDesc('x.reviewed_at');

        $page = $query->paginate(30, ['*'], 'page', max((int) ($filters['page'] ?? 1), 1));
        $page->getCollection()->transform(fn ($r) => $this->present($r));

        return $page;
    }

    public function confirm(string $kind, int $id, User $by, ?string $note = null): void
    {
        DB::transaction(function () use ($kind, $id, $by, $note) {
            if ($kind === self::KIND_LINK) {
                $payment = PurchaseRequestPayment::lockForUpdate()->findOrFail($id);
                $this->assertSubmitted($payment->status === PurchaseRequestPayment::STATUS_SUBMITTED);

                $payment->update([
                    'status' => PurchaseRequestPayment::STATUS_CONFIRMED,
                    'admin_notes' => $note,
                    'confirmed_at' => now(),
                    'confirmed_by' => $by->id,
                ]);

                $pr = $payment->purchaseRequest()->with('payments')->first();
                $paid = (float) $pr->payments->where('status', PurchaseRequestPayment::STATUS_CONFIRMED)->sum('amount_syp');
                if ($pr->procurement_batch_id === null
                    && $pr->status === PurchaseRequest::STATUS_CUSTOMER_APPROVED
                    && $pr->final_price_syp !== null && $paid >= (float) $pr->final_price_syp) {
                    $pr->update(['status' => PurchaseRequest::STATUS_PAID]);
                }

                $pr->customer?->notify(new PaymentReviewedNotification('R-'.$pr->id, (int) round((float) $payment->amount_syp), true, $note));
            } else {
                $payment = Payment::lockForUpdate()->findOrFail($id);
                $this->assertSubmitted($payment->status === 'pending');

                $payment->update(['status' => 'paid', 'paid_at' => now()]);

                // تأكيد دفع طلب متجر = بدء التجهيز (نفس سلوك اللوحة القديمة)
                $order = Order::find($payment->order_id);
                $delivery = app(OrderDeliveryService::class);
                $delivery->ensureInitialEvent($order);
                if (in_array($order->status, ['pending', 'confirmed'], true)) {
                    $delivery->transition($order, 'preparing', $by, 'تأكيد الدفع — بدء التجهيز');
                }

                $order->user?->notify(new PaymentReviewedNotification('#'.$order->id, (int) round((float) $payment->amount), true, $note));
            }
        });

        Cache::forget(OverviewService::CACHE_KEY);
    }

    public function reject(string $kind, int $id, User $by, string $reason): void
    {
        DB::transaction(function () use ($kind, $id, $by, $reason) {
            $stamp = 'رُفضت بواسطة '.$by->name.': '.$reason;

            if ($kind === self::KIND_LINK) {
                $payment = PurchaseRequestPayment::lockForUpdate()->findOrFail($id);
                $this->assertSubmitted($payment->status === PurchaseRequestPayment::STATUS_SUBMITTED);
                $payment->update(['status' => PurchaseRequestPayment::STATUS_REJECTED, 'admin_notes' => $stamp]);
                $pr = $payment->purchaseRequest;
                $pr->customer?->notify(new PaymentReviewedNotification('R-'.$pr->id, (int) round((float) $payment->amount_syp), false, $reason));
            } else {
                $payment = Payment::lockForUpdate()->findOrFail($id);
                $this->assertSubmitted($payment->status === 'pending');
                // الإيصال المرفوض يُزال حتى تستطيع الزبونة رفع إيصال جديد
                $payment->update(['receipt_path' => null, 'receipt_uploaded_at' => null, 'metadata' => array_merge((array) $payment->metadata, ['rejected' => $stamp])]);
                $order = Order::find($payment->order_id);
                $order?->user?->notify(new PaymentReviewedNotification('#'.$payment->order_id, (int) round((float) $payment->amount), false, $reason));
            }
        });

        Cache::forget(OverviewService::CACHE_KEY);
    }

    /** تقرير يوم: المؤكد حسب الطريقة، العدد، والمرفوض، وما زال بانتظار التأكيد. */
    public function daily(Carbon $day): array
    {
        $from = $day->copy()->startOfDay();
        $to = $day->copy()->endOfDay();

        $linkConfirmed = PurchaseRequestPayment::where('status', PurchaseRequestPayment::STATUS_CONFIRMED)
            ->whereBetween('confirmed_at', [$from, $to])
            ->selectRaw('method, COUNT(*) as c, SUM(amount_syp) as s')->groupBy('method')->get();
        $storeConfirmed = Payment::where('status', 'paid')->whereBetween('paid_at', [$from, $to])
            ->selectRaw('payment_method as method, COUNT(*) as c, SUM(amount) as s')->groupBy('payment_method')->get();

        $byMethod = [];
        foreach ($linkConfirmed->concat($storeConfirmed) as $row) {
            $byMethod[$row->method] ??= ['method' => $row->method, 'label' => $this->methodLabel($row->method), 'count' => 0, 'amount_syp' => 0];
            $byMethod[$row->method]['count'] += (int) $row->c;
            $byMethod[$row->method]['amount_syp'] += (int) round((float) $row->s);
        }

        return [
            'date' => $day->toDateString(),
            'confirmed_total_syp' => array_sum(array_column($byMethod, 'amount_syp')),
            'confirmed_count' => array_sum(array_column($byMethod, 'count')),
            'by_method' => array_values($byMethod),
            'rejected_count' => PurchaseRequestPayment::where('status', PurchaseRequestPayment::STATUS_REJECTED)->whereBetween('updated_at', [$from, $to])->count(),
            'waiting_count' => PurchaseRequestPayment::where('status', PurchaseRequestPayment::STATUS_SUBMITTED)->count()
                + Payment::where('status', 'pending')->whereNotNull('receipt_path')->count(),
        ];
    }

    public function methodLabel(?string $method): string
    {
        return match ($method) {
            'cash' => 'نقداً',
            'sham_cash' => 'شام كاش',
            'cash_on_delivery' => 'الدفع عند الاستلام',
            'store_credit' => 'رصيد وصلة',
            default => config("payments.methods.$method") ?? config("payments.paused.$method") ?? (string) $method,
        };
    }

    private function assertSubmitted(bool $ok): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['payment' => 'هذه الدفعة ليست بانتظار التأكيد (ربما راجعتها موظفة أخرى).']);
        }
    }

    private function present(object $r): array
    {
        return [
            'kind' => $r->kind,
            'id' => (int) $r->id,
            'order_type' => $r->kind === self::KIND_LINK ? 'links' : 'store',
            'order_id' => (int) $r->order_id,
            'reference' => $r->reference,
            'basket_id' => $r->basket_id ? (int) $r->basket_id : null,
            'customer' => ['id' => $r->customer_id ? (int) $r->customer_id : null, 'name' => $r->customer_name, 'phone' => $r->customer_phone],
            'amount_syp' => (int) round((float) $r->amount_syp),
            'method' => $r->method,
            'method_label' => $this->methodLabel($r->method),
            'status' => $r->status,
            'status_label' => self::STATUS_LABELS[$r->status] ?? $r->status,
            'receipt_url' => $r->receipt_path ? (str_starts_with($r->receipt_path, 'http') ? $r->receipt_path : Storage::disk('public')->url($r->receipt_path)) : null,
            'note' => $r->note,
            'admin_note' => $r->admin_notes,
            'created_at' => $r->created_at ? Carbon::parse($r->created_at)->toIso8601String() : null,
            'reviewed_at' => $r->status !== 'submitted' && $r->reviewed_at ? Carbon::parse($r->reviewed_at)->toIso8601String() : null,
        ];
    }
}
