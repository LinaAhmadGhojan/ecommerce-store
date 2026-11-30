<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * يسمح فقط للمستخدم صاحب دور admin بالوصول إلى لوحة الإدارة.
 * المستخدم المسجّل بدور آخر (زبونة، بائع، مندوب) يُخرَج ويُعاد لصفحة دخول الإدارة.
 */
class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isAdmin()) {
            if ($request->expectsJson()) {
                abort(403, 'غير مصرّح لك بالوصول إلى لوحة الإدارة.');
            }

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('admin.login')
                ->withErrors(['email' => 'هذا الحساب لا يملك صلاحية الدخول إلى لوحة الإدارة.']);
        }

        if (! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('admin.login')
                ->withErrors(['email' => 'هذا الحساب موقوف.']);
        }

        return $next($request);
    }
}
