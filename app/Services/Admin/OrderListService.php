<?php

namespace App\Services\Admin;

use App\Models\ExpressErrandRequest;
use App\Models\PurchaseRequest;
use App\Services\Delivery\OrderDeliveryService;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * قائمة واحدة لكل الطلبات (D5.1): متجر + روابط (شي إن) + إكسبرس.
 * استعلام UNION واحد مع ترقيم صفحات حقيقي في القاعدة — لا تحميل لكل الطلبات في الذاكرة.
 */
class OrderListService
{
    /** حالات منتهية لا تظهر في «الحالية» */
    public const FINISHED = [
        'store' => ['delivered', 'cancelled', 'returned'],
        'links' => [PurchaseRequest::STATUS_CANCELLED, PurchaseRequest::STATUS_REJECTED, PurchaseRequest::STATUS_RECEIVED],
        'express' => [ExpressErrandRequest::STATUS_DELIVERED, ExpressErrandRequest::STATUS_CANCELLED],
    ];

    public const TYPE_LABELS = ['store' => 'متجر', 'links' => 'رابط', 'express' => 'إكسبرس'];

    /**
     * @param  list<string>  $types  الأنواع المسموحة لهذا المستخدم
     * @param  array{type?: string, status?: string, late?: bool, q?: string, page?: int, per_page?: int}  $filters
     */
    public function paginate(array $types, array $filters): LengthAwarePaginator
    {
        $type = $filters['type'] ?? null;
        if ($type && in_array($type, $types, true)) {
            $types = [$type];
        }

        $now = now();
        $branches = [];
        foreach ($types as $t) {
            $branches[] = $this->branch($t, $filters, $now);
        }

        if ($branches === []) {
            return new LengthAwarePaginator([], 0, 20);
        }

        $union = array_shift($branches);
        foreach ($branches as $b) {
            $union->unionAll($b);
        }

        $query = DB::query()->fromSub($union, 'o')
            ->leftJoin('users as u', 'u.id', '=', 'o.customer_id')
            ->select('o.*', 'u.name as customer_name', 'u.phone as customer_phone');

        if ($q = trim((string) ($filters['q'] ?? ''))) {
            $digits = preg_replace('/\D+/', '', $q);
            $query->where(function (Builder $w) use ($q, $digits) {
                $w->where('u.name', 'like', "%{$q}%")->orWhere('o.reference', 'like', "%{$q}%");
                if (strlen($digits) >= 3) {
                    $w->orWhere('u.phone', 'like', "%{$digits}%");
                }
                if (ctype_digit($q)) {
                    $w->orWhere('o.id', (int) $q);
                }
            });
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 20), 5), 100);
        $page = max((int) ($filters['page'] ?? 1), 1);

        $paginator = $query->orderByDesc('o.created_at')->orderByDesc('o.id')->paginate($perPage, ['*'], 'page', $page);

        $paginator->getCollection()->transform(fn ($row) => $this->present($row, $now));

        return $paginator;
    }

    private function branch(string $type, array $filters, Carbon $now): Builder
    {
        $q = match ($type) {
            'store' => DB::table('orders')->selectRaw(
                "'store' as type, id, CONCAT('#', id) as reference, user_id as customer_id, status,
                 total as amount_syp, NULL as basket_id, created_at, updated_at"
            ),
            'links' => DB::table('purchase_requests')->selectRaw(
                "'links' as type, id, CONCAT('R-', id) as reference, customer_id, status,
                 final_price_syp as amount_syp, procurement_batch_id as basket_id, created_at, updated_at"
            ),
            'express' => DB::table('express_errand_requests')->selectRaw(
                "'express' as type, id, COALESCE(reference, CONCAT('E-', id)) as reference, user_id as customer_id, status,
                 quote_total_syp as amount_syp, NULL as basket_id, created_at, updated_at"
            ),
        };

        $status = $filters['status'] ?? 'active';
        if ($status === 'active') {
            $q->whereNotIn('status', self::FINISHED[$type]);
        } elseif ($status === 'finished') {
            $q->whereIn('status', self::FINISHED[$type]);
        } elseif ($status && $status !== 'all') {
            $q->where('status', $status);
        }

        if (! empty($filters['late'])) {
            $this->onlyLate($q, $type, $now);
        }

        return $q;
    }

    /** نفس حدود «المتأخر» في الرئيسية (config/panel.php) */
    public function onlyLate(Builder $q, string $type, Carbon $now): void
    {
        $limits = config("panel.late_after_hours.{$type}", []);
        if ($limits === []) {
            $q->whereRaw('1 = 0');

            return;
        }

        $q->where(function (Builder $w) use ($limits, $now) {
            foreach ($limits as $status => $hours) {
                $w->orWhere(fn (Builder $x) => $x->where('status', $status)->where('updated_at', '<', $now->copy()->subHours($hours)));
            }
        });
    }

    public function isLate(string $type, string $status, ?string $updatedAt, Carbon $now): bool
    {
        $hours = config("panel.late_after_hours.{$type}.{$status}");

        return $hours !== null && $updatedAt !== null && Carbon::parse($updatedAt)->lt($now->copy()->subHours($hours));
    }

    public static function statusLabel(string $type, string $status): string
    {
        return match ($type) {
            'store' => OrderDeliveryService::STATUSES[$status] ?? $status,
            'links' => PurchaseRequest::STATUS_LABELS[$status] ?? $status,
            'express' => ExpressErrandRequest::STATUS_LABELS[$status] ?? $status,
            default => $status,
        };
    }

    private function present(object $row, Carbon $now): array
    {
        return [
            'type' => $row->type,
            'type_label' => self::TYPE_LABELS[$row->type] ?? $row->type,
            'id' => (int) $row->id,
            'reference' => $row->reference,
            'customer' => ['id' => $row->customer_id ? (int) $row->customer_id : null, 'name' => $row->customer_name, 'phone' => $row->customer_phone],
            'status' => $row->status,
            'status_label' => self::statusLabel($row->type, (string) $row->status),
            'finished' => in_array($row->status, self::FINISHED[$row->type] ?? [], true),
            'is_late' => $this->isLate($row->type, (string) $row->status, $row->updated_at, $now),
            'amount_syp' => $row->amount_syp !== null ? (int) round((float) $row->amount_syp) : null,
            'basket_id' => $row->basket_id ? (int) $row->basket_id : null,
            'created_at' => $row->created_at ? Carbon::parse($row->created_at)->toIso8601String() : null,
            'updated_at' => $row->updated_at ? Carbon::parse($row->updated_at)->toIso8601String() : null,
        ];
    }
}
