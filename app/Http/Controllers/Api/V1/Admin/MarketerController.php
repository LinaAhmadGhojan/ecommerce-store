<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\CommissionEntry;
use App\Models\Marketer;
use App\Models\User;
use App\Services\Marketing\CommissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** /api/v1/admin/marketers — المسوّقات ومحافظهن (SRS 4.7). */
class MarketerController extends Controller
{
    public function __construct(private CommissionService $commissions)
    {
    }

    public function index(): JsonResponse
    {
        $marketers = Marketer::withCount('customers')->orderByDesc('is_active')->orderBy('name')->get();

        return response()->json([
            'data' => $marketers->map(fn (Marketer $m) => $this->row($m) + $this->commissions->balance($m))->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $data['code'] = $data['code'] ?? $this->uniqueCode($data['name']);

        $data['commission_percent'] = $data['commission_percent'] ?? 5;
        $m = Marketer::create($data)->fresh();

        return response()->json(['marketer' => $this->row($m->loadCount('customers'))], 201);
    }

    public function show(Marketer $marketer): JsonResponse
    {
        $marketer->loadCount('customers');
        $running = 0;
        $entries = $marketer->entries()->with(['customer:id,name', 'creator:id,name'])->orderBy('created_at')->orderBy('id')->get()
            ->map(function (CommissionEntry $e) use (&$running) {
                $counts = $e->kind !== CommissionEntry::KIND_COMMISSION || $e->status === CommissionEntry::STATUS_AVAILABLE;
                if ($counts) {
                    $running += (int) round($e->amount_syp);
                }

                return [
                    'id' => $e->id,
                    'kind' => $e->kind,
                    'status' => $e->status,
                    'status_label' => CommissionEntry::STATUS_LABELS[$e->status] ?? $e->status,
                    'label' => match ($e->kind) {
                        CommissionEntry::KIND_COMMISSION => 'عمولة '.rtrim(rtrim(number_format($e->percent, 2), '0'), '.').'% من طلب '.($e->source_type === 'links' ? 'R-' : '#').$e->source_id.($e->customer ? ' · '.$e->customer->name : ''),
                        CommissionEntry::KIND_PAYOUT => 'سحب · '.($e->method === 'sham_cash' ? 'شام كاش' : 'نقداً').($e->reference ? ' · '.$e->reference : ''),
                        default => 'تصحيح · '.$e->note,
                    },
                    'base_syp' => $e->base_syp !== null ? (int) round($e->base_syp) : null,
                    'amount_syp' => (int) round($e->amount_syp),
                    'counts' => $counts,
                    'balance_syp' => $running,
                    'order' => $e->source_type ? ['type' => $e->source_type, 'id' => $e->source_id] : null,
                    'by' => $e->creator?->name,
                    'note' => $e->kind === CommissionEntry::KIND_COMMISSION ? $e->note : null,
                    'at' => $e->created_at?->toIso8601String(),
                ];
            });

        return response()->json([
            'marketer' => $this->row($marketer),
            'balance' => $this->commissions->balance($marketer),
            'customers' => $marketer->customers()->orderBy('name')->limit(200)->get(['id', 'name', 'phone']),
            'entries' => $entries->reverse()->values(),
        ]);
    }

    public function update(Request $request, Marketer $marketer): JsonResponse
    {
        $marketer->update($this->validated($request, $marketer));

        return $this->show($marketer);
    }

    public function payout(Request $request, Marketer $marketer): JsonResponse
    {
        $data = $request->validate([
            'amount_syp' => ['required', 'integer', 'min:1'],
            'method' => ['required', Rule::in(['cash', 'sham_cash'])],
            'reference' => ['nullable', 'string', 'max:120'],
        ], ['amount_syp.required' => 'أدخلي المبلغ.']);

        $this->commissions->payout($marketer, (int) $data['amount_syp'], $data['method'], $data['reference'] ?? null, $request->user());

        return $this->show($marketer);
    }

    public function adjust(Request $request, Marketer $marketer): JsonResponse
    {
        $data = $request->validate([
            'amount_syp' => ['required', 'integer', 'not_in:0'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ], ['reason.required' => 'اكتبي سبب التصحيح.']);

        $this->commissions->adjust($marketer, (int) $data['amount_syp'], $data['reason'], $request->user());

        return $this->show($marketer);
    }

    /**
     * ربط زبونة بمسوّقة (customers.manage). الربط أول مرة لأي موظفة؛
     * تغيير مسوّقة موجودة أو إزالتها للمديرة فقط.
     */
    public function linkCustomer(Request $request, int $customerId): JsonResponse
    {
        $customer = User::whereHas('role', fn ($r) => $r->where('name', 'customer'))->findOrFail($customerId);
        $data = $request->validate(['marketer_id' => ['nullable', 'integer', Rule::exists('marketers', 'id')->where('is_active', true)]],
            ['marketer_id.exists' => 'اختاري مسوّقة فعّالة.']);

        $new = $data['marketer_id'] ?? null;
        if ($customer->marketer_id && (int) $customer->marketer_id !== (int) $new && ! $request->user()->isAdmin()) {
            throw ValidationException::withMessages(['marketer_id' => 'الزبونة مربوطة بمسوّقة — تغييرها للمديرة فقط.']);
        }

        $customer->update(['marketer_id' => $new]);

        return response()->json(['marketer' => $customer->fresh('marketer')->marketer ? $this->row($customer->marketer) : null]);
    }

    public function options(): JsonResponse
    {
        return response()->json(['data' => Marketer::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code'])]);
    }

    private function validated(Request $request, ?Marketer $m = null): array
    {
        $data = $request->validate([
            'name' => [$m ? 'sometimes' : 'required', 'string', 'min:2', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'code' => ['sometimes', 'nullable', 'string', 'alpha_dash', 'max:30', Rule::unique('marketers', 'code')->ignore($m?->id)],
            'commission_percent' => ['sometimes', 'numeric', 'min:0', 'max:50'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ], ['code.unique' => 'هذا الكود مستخدم لمسوّقة أخرى.', 'code.alpha_dash' => 'الكود حروف إنكليزية وأرقام فقط.']);

        if (array_key_exists('phone', $data) && $data['phone'] !== null) {
            $data['phone'] = preg_replace('/\D+/', '', $data['phone']);
            if (Marketer::where('phone', $data['phone'])->when($m, fn ($q) => $q->whereKeyNot($m->id))->exists()) {
                throw ValidationException::withMessages(['phone' => 'هذا الرقم مسجّل لمسوّقة أخرى.']);
            }
        }
        if (isset($data['code'])) {
            $data['code'] = Str::upper($data['code']);
        }

        return $data;
    }

    private function uniqueCode(string $name): string
    {
        do {
            $code = 'W'.random_int(1000, 9999);
        } while (Marketer::where('code', $code)->exists());

        return $code;
    }

    private function row(Marketer $m): array
    {
        return [
            'id' => $m->id,
            'name' => $m->name,
            'phone' => $m->phone,
            'code' => $m->code,
            'commission_percent' => $m->commission_percent,
            'is_active' => $m->is_active,
            'notes' => $m->notes,
            'customers_count' => (int) ($m->customers_count ?? $m->customers()->count()),
        ];
    }
}
