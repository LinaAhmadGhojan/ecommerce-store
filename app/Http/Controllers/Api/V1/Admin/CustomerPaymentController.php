<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Admin\CustomerLedgerService;
use App\Services\Admin\PaymentQueueService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** /api/v1/admin/customers و /api/v1/admin/payments — الزبائن والمدفوعات (D6). */
class CustomerPaymentController extends Controller
{
    public function __construct(
        private CustomerLedgerService $customers,
        private PaymentQueueService $payments,
    ) {
    }

    // ── الزبائن ───────────────────────────────────────

    public function customers(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']]);
        $page = $this->customers->paginate($data['q'] ?? null, (int) ($data['page'] ?? 1));

        return response()->json([
            'data' => $page->items(),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function customer(int $id): JsonResponse
    {
        $user = $this->findCustomer($id);

        return response()->json([
            'customer' => [
                'id' => $user->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'email' => str_ends_with((string) $user->email, '.invalid') ? null : $user->email,
                'is_guest' => str_ends_with((string) $user->email, '.invalid'),
                'is_active' => (bool) $user->is_active,
                'joined_at' => $user->created_at?->toIso8601String(),
                'marketer' => $user->marketer ? ['id' => $user->marketer->id, 'name' => $user->marketer->name, 'code' => $user->marketer->code] : null,
            ],
        ] + $this->customers->statement($user));
    }

    public function updateCustomer(Request $request, int $id): JsonResponse
    {
        $user = $this->findCustomer($id);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
        ]);
        if (array_key_exists('phone', $data) && $data['phone'] !== null) {
            $data['phone'] = preg_replace('/\D+/', '', $data['phone']);
            $request->merge(['phone_digits' => $data['phone']]);
            $request->validate(['phone_digits' => [Rule::unique('users', 'phone')->ignore($user->id)]], ['phone_digits.unique' => 'هذا الرقم مسجّل لزبونة أخرى.']);
        }

        $user->update($data);

        return $this->customer($id);
    }

    private function findCustomer(int $id): User
    {
        return User::whereHas('role', fn ($r) => $r->where('name', 'customer'))->findOrFail($id);
    }

    // ── المدفوعات ────────────────────────────────────

    public function payments(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['submitted', 'confirmed', 'rejected', 'all'])],
            'date' => ['nullable', 'date'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $page = $this->payments->paginate($data);

        return response()->json([
            'data' => $page->items(),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function confirm(Request $request, string $kind, int $id): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:255']]);
        $this->payments->confirm($kind, $id, $request->user(), $data['note'] ?? null);

        return response()->json(['ok' => true, 'message' => 'تم تأكيد الدفعة.']);
    }

    public function reject(Request $request, string $kind, int $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => 'اكتبي سبب الرفض — سيصل للزبونة.']);
        $this->payments->reject($kind, $id, $request->user(), $data['reason']);

        return response()->json(['ok' => true, 'message' => 'تم رفض الدفعة وإبلاغ الزبونة.']);
    }

    public function daily(Request $request): JsonResponse
    {
        $data = $request->validate(['date' => ['nullable', 'date']]);

        return response()->json($this->payments->daily(isset($data['date']) ? Carbon::parse($data['date']) : today()));
    }
}
