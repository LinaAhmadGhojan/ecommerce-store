<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * يحمي /api/v1/admin/*: مستخدم نشط، دوره من أدوار اللوحة، وتوكنه صادر من دخول اللوحة
 * (توكن متجر الزبائن لا يفتح اللوحة حتى لو كان صاحبه مديراً).
 */
class EnsurePanelUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isPanelUser() || ! $this->isPanelToken($user->currentAccessToken())) {
            return response()->json(['message' => 'غير مصرّح لك بالوصول إلى لوحة الإدارة.'], 403);
        }

        if (! $user->is_active) {
            $user->currentAccessToken()?->delete();

            return response()->json(['message' => 'هذا الحساب موقوف.', 'code' => 'account_disabled'], 403);
        }

        return $next($request);
    }

    /**
     * توكنات المتجر تُنشأ بقدرة '*' فـ tokenCan() وحدها لا تكفي:
     * نشترط اسم توكن اللوحة وقدرة 'panel' مكتوبة صراحةً.
     */
    private function isPanelToken(mixed $token): bool
    {
        return $token instanceof PersonalAccessToken
            && $token->name === config('panel.token_name')
            && in_array(config('panel.token_ability'), $token->abilities ?? [], true);
    }
}
