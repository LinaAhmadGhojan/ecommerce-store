<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * يسجّل كل تغيير في لوحة الإدارة (POST/PUT/PATCH/DELETE) في audit_logs:
 * من، ماذا (اسم المسار)، على أي عنصر (من معاملات المسار)، وماذا أرسل — بعد حذف الأسرار.
 * مكان واحد يلتقط كل العمليات، فلا تُنسى عملية جديدة.
 */
class LogPanelActivity
{
    /** عمليات لا تستحق التسجيل (ضجيج) */
    private const SKIP = ['api.v1.admin.alerts.read'];

    /** حقول لا تُحفظ أبداً */
    private const SECRET = ['password', 'password_confirmation', 'token', 'current_password'];

    /** معامل المسار ← نوع العنصر */
    private const SUBJECTS = [
        'basket' => 'basket', 'purchaseRequest' => 'link_order', 'item' => 'basket_item',
        'marketer' => 'marketer', 'stage' => 'stage',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $response;
        }

        $route = $request->route();
        $name = $route?->getName();
        if (! $name || in_array($name, self::SKIP, true)) {
            return $response;
        }

        try {
            [$type, $id] = $this->subject($name, $route->parameters());

            AuditLog::create([
                'user_id' => $request->user()?->id,
                'action' => $name,
                'subject_type' => $type,
                'subject_id' => $id,
                'details' => $this->clean($request->except(self::SECRET)) ?: null,
                'status' => $response->getStatusCode(),
                'ip' => $request->ip(),
            ]);
        } catch (\Throwable $e) {
            // السجل لا يُفشل العملية نفسها أبداً
            Log::warning('audit.write_failed', ['action' => $name, 'error' => $e->getMessage()]);
        }

        return $response;
    }

    private function subject(string $name, array $params): array
    {
        foreach (self::SUBJECTS as $param => $type) {
            if (isset($params[$param])) {
                $v = $params[$param];

                return [$type, is_object($v) ? $v->getKey() : (int) $v];
            }
        }

        if (isset($params['id'])) {
            $type = match (true) {
                str_contains($name, '.orders.store.') => 'store_order',
                str_contains($name, '.orders.express.') => 'express_order',
                str_contains($name, '.payments.') => ($params['kind'] ?? '') === 'store' ? 'store_payment' : 'link_payment',
                str_contains($name, '.customers.') => 'customer',
                str_contains($name, '.staff.') => 'staff',
                default => null,
            };

            return [$type, (int) $params['id']];
        }

        return [str_contains($name, '.settings.') ? 'setting' : null, null];
    }

    /** يحذف الملفات ويقصّ النصوص الطويلة حتى يبقى السجل صغيراً */
    private function clean(array $data, int $depth = 0): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            if ($v instanceof UploadedFile) {
                $out[$k] = '[صورة]';
            } elseif (is_array($v)) {
                $out[$k] = $depth < 3 ? $this->clean($v, $depth + 1) : '[…]';
            } elseif (is_string($v)) {
                $out[$k] = mb_substr($v, 0, 300);
            } elseif (is_scalar($v) || $v === null) {
                $out[$k] = $v;
            }
        }

        return $out;
    }
}
