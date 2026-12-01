<?php

namespace App\Services\Admin;

use App\Models\PurchaseRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * الزبائن (D6.1): قائمة بالمستحق والمدفوع والباقي، وكشف حساب لكل زبونة.
 * كل المبالغ بالليرة. ما «عليها»: طلبات الروابط/السلال الفعّالة + طلبات المتجر غير الملغاة.
 * ما «دفعته»: دفعات الروابط المؤكدة + دفعات المتجر المدفوعة.
 */
class CustomerLedgerService
{
    private const DEAD_LINKS = [PurchaseRequest::STATUS_CANCELLED, PurchaseRequest::STATUS_REJECTED];

    private const DEAD_ORDERS = ['cancelled', 'returned'];

    public function paginate(?string $q, int $page): LengthAwarePaginator
    {
        $query = User::query()
            ->whereHas('role', fn (Builder $r) => $r->where('name', 'customer'))
            ->select('users.id', 'users.name', 'users.phone', 'users.email', 'users.is_active', 'users.created_at')
            ->selectSub($this->dueLinks(), 'due_links')
            ->selectSub($this->dueOrders(), 'due_orders')
            ->selectSub($this->paidLinks(), 'paid_links')
            ->selectSub($this->paidOrders(), 'paid_orders')
            ->selectSub(
                DB::table('purchase_requests')->selectRaw('COUNT(*)')->whereColumn('customer_id', 'users.id')->whereNotIn('status', self::DEAD_LINKS),
                'links_count'
            )
            ->selectSub(
                DB::table('orders')->selectRaw('COUNT(*)')->whereColumn('user_id', 'users.id')->whereNotIn('status', self::DEAD_ORDERS),
                'orders_count'
            )
            ->selectSub(
                DB::table('purchase_requests')->selectRaw('MAX(created_at)')->whereColumn('customer_id', 'users.id'),
                'last_link_at'
            )
            ->selectSub(
                DB::table('orders')->selectRaw('MAX(created_at)')->whereColumn('user_id', 'users.id'),
                'last_order_at'
            );

        if ($q = trim((string) $q)) {
            $digits = preg_replace('/\D+/', '', $q);
            $query->where(function (Builder $w) use ($q, $digits) {
                $w->where('users.name', 'like', "%{$q}%");
                if (strlen($digits) >= 3) {
                    $w->orWhere('users.phone', 'like', "%{$digits}%");
                }
            });
        }

        // من عليها مبلغ أولاً، ثم الأحدث نشاطاً
        $query->orderByRaw('(COALESCE(due_links,0) + COALESCE(due_orders,0) - COALESCE(paid_links,0) - COALESCE(paid_orders,0)) DESC')
            ->orderByDesc('users.created_at');

        $result = $query->paginate(25, ['*'], 'page', max($page, 1));
        $result->getCollection()->transform(fn (User $u) => $this->row($u));

        return $result;
    }

    /** كشف حساب: كل حركة مع الرصيد الجاري */
    public function statement(User $customer): array
    {
        $entries = collect();

        foreach ($customer->hasMany(PurchaseRequest::class, 'customer_id')->with(['procurementBatch:id,title', 'payments'])->get() as $pr) {
            if (! in_array($pr->status, self::DEAD_LINKS, true) && $pr->final_price_syp !== null) {
                $entries->push([
                    'date' => $pr->created_at, 'kind' => 'debit', 'type' => 'links', 'order_id' => $pr->id,
                    'label' => 'طلب R-'.$pr->id.($pr->procurementBatch ? ' · '.$pr->procurementBatch->title : ''),
                    'amount_syp' => (int) round((float) $pr->final_price_syp), 'status_label' => $pr->statusLabel(),
                ]);
            }
            foreach ($pr->payments as $p) {
                if ($p->status === 'confirmed') {
                    $entries->push([
                        'date' => $p->confirmed_at ?? $p->created_at, 'kind' => 'credit', 'type' => 'links', 'order_id' => $pr->id,
                        'label' => 'دفعة · '.app(PaymentQueueService::class)->methodLabel($p->method).' · R-'.$pr->id,
                        'amount_syp' => (int) round((float) $p->amount_syp), 'status_label' => 'مؤكدة',
                    ]);
                }
            }
        }

        foreach ($customer->hasMany(\App\Models\Order::class, 'user_id')->with('payment')->get() as $o) {
            if (! in_array($o->status, self::DEAD_ORDERS, true)) {
                $entries->push([
                    'date' => $o->placed_at ?? $o->created_at, 'kind' => 'debit', 'type' => 'store', 'order_id' => $o->id,
                    'label' => 'طلب متجر #'.$o->id, 'amount_syp' => (int) round((float) $o->total),
                    'status_label' => \App\Services\Delivery\OrderDeliveryService::STATUSES[$o->status] ?? $o->status,
                ]);
                if ($o->payment && $o->payment->status === 'paid') {
                    $entries->push([
                        'date' => $o->payment->paid_at ?? $o->payment->updated_at, 'kind' => 'credit', 'type' => 'store', 'order_id' => $o->id,
                        'label' => 'دفعة · '.app(PaymentQueueService::class)->methodLabel($o->payment->payment_method).' · #'.$o->id,
                        'amount_syp' => (int) round((float) $o->payment->amount), 'status_label' => 'مدفوعة',
                    ]);
                }
            }
        }

        $running = 0;
        $rows = $entries->sortBy(fn ($e) => $e['date']?->timestamp ?? 0)->values()->map(function ($e) use (&$running) {
            $running += $e['kind'] === 'debit' ? $e['amount_syp'] : -$e['amount_syp'];

            return array_merge($e, ['date' => $e['date']?->toIso8601String(), 'balance_syp' => $running]);
        });

        $due = $rows->where('kind', 'debit')->sum('amount_syp');
        $paid = $rows->where('kind', 'credit')->sum('amount_syp');

        return [
            'summary' => [
                'due_syp' => $due,
                'paid_syp' => $paid,
                'balance_syp' => max($due - $paid, 0),
                'credit_syp' => max($paid - $due, 0),          // دفعت زيادة
                'store_credit_syp' => (int) round((float) ($customer->store_credit_syp ?? 0)),
            ],
            'entries' => $rows->reverse()->values(),             // الأحدث أولاً للعرض
        ];
    }

    public function row(User $u): array
    {
        $due = (int) round((float) $u->due_links + (float) $u->due_orders);
        $paid = (int) round((float) $u->paid_links + (float) $u->paid_orders);
        $last = collect([$u->last_link_at, $u->last_order_at])->filter()->map(fn ($d) => Carbon::parse($d))->max();

        return [
            'id' => $u->id,
            'name' => $u->name,
            'phone' => $u->phone,
            'email' => str_ends_with((string) $u->email, '.invalid') ? null : $u->email,
            'is_active' => (bool) $u->is_active,
            'orders_count' => (int) $u->links_count + (int) $u->orders_count,
            'due_syp' => $due,
            'paid_syp' => $paid,
            'balance_syp' => max($due - $paid, 0),
            'last_order_at' => $last?->toIso8601String(),
            'joined_at' => $u->created_at?->toIso8601String(),
        ];
    }

    private function dueLinks()
    {
        return DB::table('purchase_requests')->selectRaw('COALESCE(SUM(final_price_syp),0)')
            ->whereColumn('customer_id', 'users.id')->whereNotIn('status', self::DEAD_LINKS);
    }

    private function dueOrders()
    {
        return DB::table('orders')->selectRaw('COALESCE(SUM(total),0)')
            ->whereColumn('user_id', 'users.id')->whereNotIn('status', self::DEAD_ORDERS);
    }

    private function paidLinks()
    {
        return DB::table('purchase_request_payments as pp')->join('purchase_requests as pr', 'pr.id', '=', 'pp.purchase_request_id')
            ->selectRaw('COALESCE(SUM(pp.amount_syp),0)')
            ->whereColumn('pr.customer_id', 'users.id')->where('pp.status', 'confirmed')->whereNotIn('pr.status', self::DEAD_LINKS);
    }

    private function paidOrders()
    {
        return DB::table('payments as p')->join('orders as o', 'o.id', '=', 'p.order_id')
            ->selectRaw('COALESCE(SUM(p.amount),0)')
            ->whereColumn('o.user_id', 'users.id')->where('p.status', 'paid')->whereNotIn('o.status', self::DEAD_ORDERS);
    }
}
