<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAlert;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /api/v1/admin/alerts — جرس اللوحة (D8.1).
 * كل موظفة ترى فقط إشعارات أقسامها، وقراءتها خاصة بها.
 * اللوحة تسأل كل 15 ثانية بـ after_id فلا يُعاد إرسال ما وصل سابقاً.
 */
class AlertController extends Controller
{
    /** نوع الإشعار ← الصلاحية اللازمة لرؤيته */
    private const TYPE_PERMISSION = [
        'order_new' => 'orders.manage',
        'order_status' => 'orders.manage',
        'link_new' => 'orders.manage',
        'payment_receipt' => 'payments.manage',
        'express_new' => 'express.manage',
    ];

    /** أنواع تستحق صوت تنبيه (طلب جديد أو مال) */
    private const LOUD = ['order_new', 'link_new', 'express_new', 'payment_receipt'];

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $afterId = (int) $request->query('after_id', 0);

        $base = $this->visible($user);

        $items = (clone $base)
            ->when($afterId > 0, fn (Builder $q) => $q->where('admin_alerts.id', '>', $afterId))
            ->leftJoin('admin_alert_reads as r', fn ($j) => $j->on('r.admin_alert_id', '=', 'admin_alerts.id')->where('r.user_id', $user->id))
            ->select('admin_alerts.*', 'r.read_at as my_read_at')
            ->orderByDesc('admin_alerts.id')
            ->limit(30)
            ->get();

        return response()->json([
            'unread' => $this->unreadCount($user),
            'latest_id' => (int) (clone $base)->max('admin_alerts.id'),
            'items' => $items->map(fn (AdminAlert $a) => [
                'id' => $a->id,
                'type' => $a->type,
                'title' => $a->title,
                'body' => $a->body,
                'href' => $this->href($a),
                'loud' => in_array($a->type, self::LOUD, true),
                'read' => $a->my_read_at !== null,
                'created_at' => $a->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    /** تعليم كمقروء: ids محددة أو كل الظاهر لها */
    public function read(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate(['ids' => ['nullable', 'array', 'max:200'], 'ids.*' => ['integer']]);

        $ids = $this->visible($user)
            ->when(! empty($data['ids']), fn (Builder $q) => $q->whereIn('admin_alerts.id', $data['ids']))
            ->whereNotExists(fn ($q) => $q->from('admin_alert_reads')->whereColumn('admin_alert_id', 'admin_alerts.id')->where('user_id', $user->id))
            ->pluck('admin_alerts.id');

        if ($ids->isNotEmpty()) {
            DB::table('admin_alert_reads')->insertOrIgnore($ids->map(fn ($id) => [
                'admin_alert_id' => $id, 'user_id' => $user->id, 'read_at' => now(),
            ])->all());
        }

        return response()->json(['unread' => $this->unreadCount($user)]);
    }

    private function visible(User $user): Builder
    {
        $types = array_keys(array_filter(self::TYPE_PERMISSION, fn ($perm) => $user->hasPanelPermission($perm)));

        return AdminAlert::query()
            ->whereIn('admin_alerts.type', $types ?: ['__none__'])
            ->where('admin_alerts.created_at', '>=', now()->subDays(30));
    }

    private function unreadCount(User $user): int
    {
        return $this->visible($user)
            ->whereNotExists(fn ($q) => $q->from('admin_alert_reads')->whereColumn('admin_alert_id', 'admin_alerts.id')->where('user_id', $user->id))
            ->count();
    }

    /** رابط داخل اللوحة الجديدة (روابط الإشعارات القديمة تشير للوحة Blade) */
    private function href(AdminAlert $a): ?string
    {
        $m = $a->meta ?? [];

        return match (true) {
            $a->type === 'payment_receipt' => '/payments',
            isset($m['order_id']) => '/orders/store/'.$m['order_id'],
            isset($m['purchase_request_id']) => '/orders/links/'.$m['purchase_request_id'],
            isset($m['express_id']) => '/orders/express/'.$m['express_id'],
            default => null,
        };
    }
}
