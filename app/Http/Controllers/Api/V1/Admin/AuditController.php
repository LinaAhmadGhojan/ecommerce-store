<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET /api/v1/admin/audit — سجل النشاط (D9) للمديرة: من فعل ماذا ومتى. */
class AuditController extends Controller
{
    private const LABELS = [
        'api.v1.admin.login' => 'دخول اللوحة',
        'api.v1.admin.logout' => 'خروج من اللوحة',
        'api.v1.admin.baskets.store' => 'فتح سلة جديدة',
        'api.v1.admin.baskets.update' => 'تعديل سلة (الكراتين/التواريخ)',
        'api.v1.admin.baskets.close' => 'تسكير سلة',
        'api.v1.admin.baskets.customers.add' => 'إضافة زبونة لسلة',
        'api.v1.admin.baskets.customers.remove' => 'إزالة زبونة من سلة',
        'api.v1.admin.baskets.customers.update' => 'تعديل مبلغ زبونة أو مكان استلامها',
        'api.v1.admin.baskets.items.add' => 'إضافة قطعة',
        'api.v1.admin.baskets.items.update' => 'تعديل قطعة',
        'api.v1.admin.baskets.items.remove' => 'حذف قطعة',
        'api.v1.admin.baskets.payments.add' => 'تسجيل دفعة في سلة',
        'api.v1.admin.baskets.stages' => 'تحديث مرحلة شحن',
        'api.v1.admin.baskets.eta' => 'تثبيت موعد تسليم',
        'api.v1.admin.baskets.sorting.start' => 'بدء الفرز',
        'api.v1.admin.baskets.sorting.mark' => 'فرز قطعة (وصلت/ناقصة/تالفة)',
        'api.v1.admin.baskets.sorting.pack' => 'تغليف طرد زبونة',
        'api.v1.admin.baskets.sorting.unpack' => 'إلغاء تغليف طرد',
        'api.v1.admin.orders.store.status' => 'تغيير حالة طلب متجر',
        'api.v1.admin.orders.store.driver' => 'إسناد مندوب',
        'api.v1.admin.orders.express.status' => 'تغيير حالة إكسبرس',
        'api.v1.admin.payments.confirm' => 'تأكيد دفعة',
        'api.v1.admin.payments.reject' => 'رفض دفعة',
        'api.v1.admin.customers.update' => 'تعديل بيانات زبونة',
        'api.v1.admin.customers.marketer' => 'ربط زبونة بمسوّقة',
        'api.v1.admin.catalog.products.store' => 'إضافة منتج',
        'api.v1.admin.catalog.products.update' => 'تعديل منتج',
        'api.v1.admin.catalog.products.destroy' => 'حذف/إخفاء منتج',
        'api.v1.admin.catalog.colors.save' => 'تعديل لون منتج (صور/مقاسات/مخزون)',
        'api.v1.admin.catalog.colors.delete' => 'حذف لون منتج',
        'api.v1.admin.catalog.variants.stock' => 'تعديل مخزون',
        'api.v1.admin.catalog.categories.store' => 'إضافة تصنيف',
        'api.v1.admin.catalog.categories.update' => 'تعديل تصنيف',
        'api.v1.admin.catalog.brands.store' => 'إضافة ماركة',
        'api.v1.admin.catalog.brands.update' => 'تعديل ماركة',
        'api.v1.admin.catalog.vendors.update' => 'تعديل متجر',
        'api.v1.admin.fund.entries.store' => 'حركة بالصندوق (إضافة/سحب/موازنة)',
        'api.v1.admin.fund.archive' => 'أرشفة سلة',
        'api.v1.admin.fund.share' => 'حصة سلة بالصندوق',
        'api.v1.admin.marketers.store' => 'إضافة مسوّقة',
        'api.v1.admin.marketers.update' => 'تعديل مسوّقة',
        'api.v1.admin.marketers.payout' => 'سحب من محفظة مسوّقة',
        'api.v1.admin.marketers.adjust' => 'تصحيح محفظة مسوّقة',
        'api.v1.admin.settings.rate' => 'تغيير سعر الصرف',
        'api.v1.admin.settings.general' => 'تغيير إعدادات السلال',
        'api.v1.admin.settings.stages' => 'تعديل مرحلة شحن',
        'api.v1.admin.staff.store' => 'إضافة حساب موظف',
        'api.v1.admin.staff.update' => 'تعديل حساب موظف (دور/إيقاف)',
        'api.v1.admin.staff.password' => 'تغيير كلمة مرور موظف',
        'telegram.baskets.customers.add' => 'إضافة زبونة لسلة (من بوت تلغرام)',
        'telegram.baskets.payments.add' => 'تسجيل عربون (من بوت تلغرام)',
        'telegram.baskets.close' => 'تسكير سلة (من بوت تلغرام)',
        'telegram.baskets.archive' => 'أرشفة سلة (من بوت تلغرام)',
        'telegram.baskets.stages' => 'تحديث مرحلة شحن (من بوت تلغرام)',
        'telegram.payments.confirm' => 'تأكيد دفعة زبونة (من بوت تلغرام)',
        'telegram.payments.reject' => 'رفض دفعة زبونة (من بوت تلغرام)',
        'telegram.baskets.eta' => 'تغيير موعد الوصول (من بوت تلغرام)',
        'telegram.fund.basket_share' => 'حصة سلة بالصندوق (من بوت تلغرام)',
        'telegram.fund.deposit' => 'إضافة للصندوق (من بوت تلغرام)',
        'telegram.fund.withdraw' => 'سحب من الصندوق (من بوت تلغرام)',
        'telegram.fund.adjust' => 'موازنة الصندوق (من بوت تلغرام)',
    ];

    /** رابط العنصر داخل اللوحة */
    private const LINKS = [
        'basket' => '/baskets/%d',
        'store_order' => '/orders/store/%d',
        'express_order' => '/orders/express/%d',
        'link_order' => '/orders/links/%d',
        'customer' => '/customers/%d',
        'marketer' => '/marketers/%d',
    ];

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['nullable', 'integer'],
            'subject_type' => ['nullable', 'string', 'max:40'],
            'subject_id' => ['nullable', 'integer'],
            'date' => ['nullable', 'date'],
            'failed' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $page = AuditLog::with('user:id,name')
            ->when($data['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($data['subject_type'] ?? null, fn ($q, $v) => $q->where('subject_type', $v))
            ->when($data['subject_id'] ?? null, fn ($q, $v) => $q->where('subject_id', $v))
            ->when($data['date'] ?? null, fn ($q, $v) => $q->whereDate('created_at', $v))
            ->when(! empty($data['failed']), fn ($q) => $q->where('status', '>=', 400))
            ->orderByDesc('id')
            ->paginate(40, ['*'], 'page', (int) ($data['page'] ?? 1));

        return response()->json([
            'data' => collect($page->items())->map(fn (AuditLog $l) => [
                'id' => $l->id,
                'user' => $l->user?->name ?? ($l->action === 'api.v1.admin.login' ? ($l->details['email'] ?? 'مجهول') : 'مجهول'),
                'action' => $l->action,
                'label' => self::LABELS[$l->action] ?? $l->action,
                'ok' => $l->status < 400,
                'status' => $l->status,
                'subject_type' => $l->subject_type,
                'subject_id' => $l->subject_id,
                'href' => isset(self::LINKS[$l->subject_type]) && $l->subject_id ? sprintf(self::LINKS[$l->subject_type], $l->subject_id) : null,
                'summary' => $this->summary($l),
                'ip' => $l->ip,
                'at' => $l->created_at?->toIso8601String(),
            ])->values(),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** سطر قصير مفهوم من التفاصيل (المبلغ، الحالة، السعر…) */
    private function summary(AuditLog $l): ?string
    {
        $d = $l->details ?? [];
        $parts = [];
        foreach ([
            'amount_syp' => fn ($v) => number_format((int) $v).' ل.س',
            'status' => fn ($v) => 'الحالة: '.$v,
            'stage' => fn ($v) => 'المرحلة: '.$v,
            'rate' => fn ($v) => 'السعر: '.$v,
            'cartons_count' => fn ($v) => 'كراتين: '.$v,
            'reason' => fn ($v) => 'السبب: '.$v,
            'role' => fn ($v) => 'الدور: '.$v,
            'is_active' => fn ($v) => $v ? 'تفعيل' : 'إيقاف',
            'name' => fn ($v) => $v,
            'email' => fn ($v) => $v,
        ] as $key => $fmt) {
            if (array_key_exists($key, $d) && $d[$key] !== null && $d[$key] !== '') {
                $parts[] = $fmt($d[$key]);
            }
        }

        return $parts ? implode(' · ', array_slice($parts, 0, 3)) : null;
    }
}
