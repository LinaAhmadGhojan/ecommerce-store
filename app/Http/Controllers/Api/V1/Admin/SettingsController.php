<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExchangeRate;
use App\Models\Role;
use App\Models\ShipmentStage;
use App\Models\User;
use App\Services\Admin\OverviewService;
use App\Services\Admin\PanelSettings;
use App\Services\CurrencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * الإعدادات (D7.1 — settings.manage) والموظفون (D7.2 — staff.manage).
 */
class SettingsController extends Controller
{
    /** الأدوار التي تُدار من شاشة الموظفين */
    private const STAFF_ROLES = ['admin' => 'مديرة', 'staff' => 'موظفة', 'accountant' => 'محاسبة', 'driver' => 'مندوب توصيل'];

    public function __construct(
        private PanelSettings $settings,
        private CurrencyService $currency,
    ) {
    }

    // ── الإعدادات ────────────────────────────────────

    public function show(): JsonResponse
    {
        return response()->json($this->payload());
    }

    /** سعر صرف جديد: يُحفظ كسجل جديد (التاريخ محفوظ). السلال المفتوحة تبقى على سعرها المثبّت. */
    public function updateRate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'rate' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['rate.required' => 'أدخلي سعر الصرف.']);

        $this->currency->setCurrentRate((float) $data['rate'], $data['note'] ?? null);
        Cache::forget(OverviewService::CACHE_KEY);

        return response()->json($this->payload());
    }

    public function updateGeneral(Request $request): JsonResponse
    {
        $data = $request->validate([
            'carton_fee_aed' => ['sometimes', 'numeric', 'min:0', 'max:10000'],
            'deposit_percent' => ['sometimes', 'integer', 'min:0', 'max:100'],
        ]);

        $this->settings->update($data);

        return response()->json($this->payload());
    }

    public function updateStage(Request $request, ShipmentStage $stage): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'message_template' => ['sometimes', 'string', 'min:5', 'max:500'],
            'default_days' => ['sometimes', 'integer', 'min:0', 'max:90'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        // «تم الطلب» تُسجَّل تلقائياً عند التسكير — لا تُوقف
        if (($data['is_active'] ?? true) === false && $stage->key === 'ordered') {
            throw ValidationException::withMessages(['is_active' => 'مرحلة «تم الطلب» أساسية وتُسجَّل عند التسكير — لا يمكن إيقافها.']);
        }

        $stage->update($data);

        return response()->json($this->payload());
    }

    private function payload(): array
    {
        $current = ExchangeRate::current();

        return [
            'exchange_rate' => [
                'rate' => $this->currency->currentAedToSypRate(),
                'set_at' => $current?->created_at?->toIso8601String(),
                'set_by' => $current?->set_by ? User::find($current->set_by)?->name : null,
                'history' => ExchangeRate::query()->latest('id')->limit(6)->get()->map(fn ($r) => [
                    'rate' => (float) $r->rate,
                    'note' => $r->notes,
                    'at' => $r->created_at?->toIso8601String(),
                ])->values(),
            ],
            'carton_fee_aed' => $this->settings->cartonFeeAed(),
            'deposit_percent' => $this->settings->depositPercent(),
            'stages' => ShipmentStage::orderBy('sort')->get()->map(fn (ShipmentStage $s) => [
                'id' => $s->id,
                'key' => $s->key,
                'name' => $s->name,
                'message_template' => $s->message_template,
                'default_days' => $s->default_days,
                'is_active' => $s->is_active,
            ])->values(),
        ];
    }

    // ── الموظفون ──────────────────────────────────────

    public function staff(): JsonResponse
    {
        $users = User::with('role')
            ->whereHas('role', fn ($r) => $r->whereIn('name', array_keys(self::STAFF_ROLES)))
            ->orderByDesc('is_active')->orderBy('name')
            ->get();

        return response()->json([
            'data' => $users->map(fn (User $u) => $this->staffRow($u))->values(),
            'roles' => collect(self::STAFF_ROLES)->map(fn ($label, $key) => [
                'key' => $key,
                'label' => $label,
                'permissions' => collect(config("panel.roles.$key", []))->map(fn ($p) => $p === '*' ? 'كل الصلاحيات' : (config("panel.permissions.$p") ?? $p))->values(),
            ])->values(),
        ]);
    }

    public function createStaff(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', Rule::in(array_keys(self::STAFF_ROLES))],
            'password' => ['required', Password::min(10)],
        ], [
            'email.unique' => 'هذا البريد مستخدم لحساب آخر.',
            'password.min' => 'كلمة المرور 10 أحرف على الأقل.',
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => Str::lower($data['email']),
            'phone' => isset($data['phone']) ? preg_replace('/\D+/', '', $data['phone']) : null,
            'password' => Hash::make($data['password']),
            'role_id' => Role::where('name', $data['role'])->value('id'),
            'is_active' => true,
        ]);

        return response()->json(['user' => $this->staffRow($user->load('role'))], 201);
    }

    public function updateStaff(Request $request, int $id): JsonResponse
    {
        $user = $this->findStaff($id);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'role' => ['sometimes', Rule::in(array_keys(self::STAFF_ROLES))],
            'is_active' => ['sometimes', 'boolean'],
            'telegram_user_id' => ['sometimes', 'nullable', 'integer', 'min:1', Rule::unique('users', 'telegram_user_id')->ignore($user->id)],
        ], ['telegram_user_id.unique' => 'رقم تلغرام هذا مربوط بحساب آخر.', 'telegram_user_id.integer' => 'رقم تلغرام أرقام فقط — يرسله البوت لها.']);

        $me = $request->user();
        $losesAdmin = ($data['role'] ?? 'admin') !== 'admin' || ($data['is_active'] ?? true) === false;

        if ($user->id === $me->id && $losesAdmin && (isset($data['role']) || isset($data['is_active']))) {
            throw ValidationException::withMessages(['user' => 'لا يمكنك إيقاف حسابك أو تغيير دورك بنفسك.']);
        }
        if ($user->isAdmin() && $losesAdmin && (isset($data['role']) || isset($data['is_active'])) && $this->activeAdmins() <= 1) {
            throw ValidationException::withMessages(['user' => 'هذه آخر مديرة فعّالة — أضيفي مديرة أخرى أولاً.']);
        }

        $update = array_intersect_key($data, array_flip(['name', 'is_active', 'telegram_user_id']));
        if (array_key_exists('phone', $data)) {
            $update['phone'] = $data['phone'] !== null ? preg_replace('/\D+/', '', $data['phone']) : null;
        }
        if (isset($data['role'])) {
            $update['role_id'] = Role::where('name', $data['role'])->value('id');
        }
        $user->update($update);

        // إيقاف الحساب أو تغيير دوره ← تسقط جلساته في اللوحة فوراً
        if (isset($data['role']) || ($data['is_active'] ?? true) === false) {
            $user->tokens()->where('name', config('panel.token_name'))->delete();
        }

        return response()->json(['user' => $this->staffRow($user->fresh('role'))]);
    }

    public function resetStaffPassword(Request $request, int $id): JsonResponse
    {
        $user = $this->findStaff($id);
        $data = $request->validate(['password' => ['required', Password::min(10)]], ['password.min' => 'كلمة المرور 10 أحرف على الأقل.']);

        $user->update(['password' => Hash::make($data['password'])]);
        $user->tokens()->where('name', config('panel.token_name'))->delete();

        return response()->json(['ok' => true, 'message' => 'تم تغيير كلمة المرور — سيُطلب منها الدخول من جديد.']);
    }

    private function findStaff(int $id): User
    {
        return User::with('role')->whereHas('role', fn ($r) => $r->whereIn('name', array_keys(self::STAFF_ROLES)))->findOrFail($id);
    }

    private function activeAdmins(): int
    {
        return User::where('is_active', true)->whereHas('role', fn ($r) => $r->where('name', 'admin'))->count();
    }

    private function staffRow(User $u): array
    {
        $lastUse = $u->tokens()->where('name', config('panel.token_name'))->max('last_used_at');

        return [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'phone' => $u->phone,
            'role' => $u->role?->name,
            'role_label' => self::STAFF_ROLES[$u->role?->name] ?? $u->role?->label,
            'is_active' => (bool) $u->is_active,
            'telegram_user_id' => $u->telegram_user_id,
            'last_seen_at' => $lastUse ? \Illuminate\Support\Carbon::parse($lastUse)->toIso8601String() : null,
        ];
    }
}
