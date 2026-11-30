<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * دخول لوحة الإدارة الجديدة (wasla-admin).
 * التوكن يُعطى لخادم Next.js فقط، وهو يحفظه في كوكي httpOnly — لا يصل لجافاسكربت المتصفح.
 */
class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'أدخلي البريد الإلكتروني.',
            'email.email' => 'البريد الإلكتروني غير صحيح.',
            'password.required' => 'أدخلي كلمة المرور.',
        ]);

        $user = User::with('role')->where('email', Str::lower($data['email']))->first();

        // رسالة واحدة لكل الحالات حتى لا نكشف أي بريد مسجّل
        if (! $user || ! Hash::check($data['password'], $user->password) || ! $user->isPanelUser()) {
            return response()->json(['message' => 'البريد أو كلمة المرور غير صحيحة.'], 401);
        }

        if (! $user->is_active) {
            return response()->json(['message' => 'هذا الحساب موقوف.', 'code' => 'account_disabled'], 403);
        }

        $expiresAt = now()->addHours(config('panel.token_hours'));
        $token = $user->createToken(config('panel.token_name'), [config('panel.token_ability')], $expiresAt);

        return response()->json([
            'token' => $token->plainTextToken,
            'expires_at' => $expiresAt->toIso8601String(),
            'user' => $this->serialize($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->serialize($request->user()->loadMissing('role'))]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'تم تسجيل الخروج.']);
    }

    private function serialize(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role?->name,
            'role_label' => $user->role?->label,
            'permissions' => $user->panelPermissions(),
        ];
    }
}
