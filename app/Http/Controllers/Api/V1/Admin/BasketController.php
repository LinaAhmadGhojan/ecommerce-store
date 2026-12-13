<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProcurementBatch;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\ShipmentStage;
use App\Models\User;
use App\Services\Baskets\BasketCalculator;
use App\Services\Baskets\BasketExport;
use App\Services\Baskets\BasketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** /api/v1/admin/baskets — شاشة السلال (D4.2). */
class BasketController extends Controller
{
    private const ITEM_RULES = [
        'product_name' => ['nullable', 'string', 'max:255'],
        'price_syp' => ['nullable', 'numeric', 'min:0', 'max:1000000000'], // سعر الزبونة بالليرة — اختياري (يُسعَّر لاحقاً)
        'price_aed' => ['nullable', 'numeric', 'min:0', 'max:100000'],      // تكلفة شي إن — اختياري
        'quantity' => ['nullable', 'integer', 'min:1', 'max:500'],
        'size' => ['nullable', 'string', 'max:40'],
        'color' => ['nullable', 'string', 'max:40'],
        'kind' => ['nullable', 'in:product,accessory'],
        'image' => ['nullable', 'image', 'max:8192'],
    ];

    private const MESSAGES = [
        'items.*.price_syp.required_without' => 'كل قطعة تحتاج صورة أو سعراً.',
        'price_syp.required_without' => 'القطعة تحتاج صورة أو سعراً.',
        'items.required' => 'أضيفي قطعة واحدة على الأقل.',
        'image' => 'الملف يجب أن يكون صورة.',
        'items.*.image.image' => 'الملف يجب أن يكون صورة.',
        'customer_id.required_without' => 'اختاري الزبونة أو أدخلي اسمها.',
        'amount_syp.required' => 'أدخلي المبلغ.',
        'cartons_count.min' => 'عدد الكراتين لا يقل عن 1.',
        'exchange_rate.required' => 'سعر الدرهم إلزامي — أدخليه (كم ليرة لكل 1 درهم).',
        'exchange_rate.numeric' => 'سعر الدرهم لازم يكون رقماً.',
        'exchange_rate.min' => 'سعر الدرهم لازم يكون أكبر من صفر.',
        'currency.in' => 'العملة: ليرة أو دولار أو درهم.',
    ];

    public function __construct(
        private BasketService $baskets,
        private BasketCalculator $calculator,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $status = $request->query('status', 'active');

        $query = ProcurementBatch::query()->with(['purchaseRequests.items', 'purchaseRequests.payments'])->latest('id');
        match ($status) {
            'open' => $query->where('status', ProcurementBatch::STATUS_OPEN),
            'closed' => $query->where('status', '!=', ProcurementBatch::STATUS_OPEN),
            'active' => $query->where(fn ($q) => $q->where('status', ProcurementBatch::STATUS_OPEN)->orWhereNull('stage')->orWhere('stage', '!=', 'ready')),
            default => null,
        };

        $stages = ShipmentStage::active()->pluck('name', 'key');

        $data = $query->limit(100)->get()->map(function (ProcurementBatch $b) use ($stages) {
            $s = $this->calculator->calculate($b)['summary'];

            return $this->basketRow($b, $stages) + ['summary' => [
                'customers' => $s['customers'],
                'pieces' => $s['pieces'],
                'due_syp' => $s['due_syp'],
                'paid_syp' => $s['paid_syp'],
                'balance_syp' => $s['balance_syp'],
            ]];
        });

        // آخر سعر درهم من الإعدادات — يُعبّأ مسبقاً بنموذج «سلة جديدة» وتقدر الموظفة تعدّله
        return response()->json(['data' => $data, 'current_exchange_rate' => app(\App\Services\CurrencyService::class)->currentAedToSypRate()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:120'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'exchange_rate' => ['required', 'numeric', 'min:0.0001', 'max:1000000'],
        ], ['ends_at.after_or_equal' => 'تاريخ النهاية يجب أن يكون بعد البداية.'] + self::MESSAGES);

        $basket = $this->baskets->create($data, $request->user());

        return response()->json($this->detail($basket), 201);
    }

    public function show(ProcurementBatch $basket): JsonResponse
    {
        return response()->json($this->detail($basket));
    }

    public function update(Request $request, ProcurementBatch $basket): JsonResponse
    {
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:120'],
            'starts_at' => ['sometimes', 'date'],
            'ends_at' => ['sometimes', 'date'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'cartons_count' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:200'],
            'carton_fee_aed' => ['sometimes', 'numeric', 'min:0', 'max:10000'],
            'shein_total_aed' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:10000000'],
            'exchange_rate' => ['sometimes', 'required', 'numeric', 'min:0.0001', 'max:1000000'],
        ], self::MESSAGES);

        return response()->json($this->detail($this->baskets->update($basket, $data)));
    }

    public function addCustomer(Request $request, ProcurementBatch $basket): JsonResponse
    {
        $data = $request->validate([
            'customer_id' => ['required_without:name', 'nullable', 'integer', 'exists:users,id'],
            'name' => ['required_without:customer_id', 'nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:1000'],
            'agreed_total_syp' => ['nullable', 'numeric', 'min:0', 'max:1000000000'],
            'pickup_location' => ['nullable', 'string', 'max:160'],
            'currency' => ['nullable', Rule::in(BasketService::CURRENCIES)],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            ...collect(self::ITEM_RULES)->mapWithKeys(fn ($r, $k) => ["items.*.$k" => $r])->all(),
            'items.*.price_syp' => ['nullable', 'required_without:items.*.image', 'numeric', 'min:0', 'max:1000000000'],
        ], self::MESSAGES);

        $customer = isset($data['customer_id'])
            ? User::findOrFail($data['customer_id'])
            : $this->baskets->quickCustomer($data['name'], $data['phone'] ?? null);

        // الزبونة الموجودة بالسلة تحافظ على عملتها؛ الجديدة تاخد العملة المختارة (ليرة افتراضياً)
        $existing = PurchaseRequest::query()
            ->where('procurement_batch_id', $basket->id)
            ->where('customer_id', $customer->id)
            ->whereNotIn('status', [PurchaseRequest::STATUS_CANCELLED, PurchaseRequest::STATUS_REJECTED])
            ->first();
        $currency = $existing?->currency ?? ($data['currency'] ?? 'SYP');

        $items = [];
        foreach ($data['items'] as $i => $item) {
            // الأسعار تُدخل بعملة الزبونة وتُحفظ بالليرة
            $item['price_syp'] = $this->baskets->toSyp($basket, $currency, $item['price_syp'] ?? null);
            $items[] = $item + ['image' => $request->file("items.$i.image")];
        }

        $pr = $this->baskets->addCustomer($basket, $customer, $items, $data['note'] ?? null, [
            'agreed_total_syp' => $this->baskets->toSyp($basket, $currency, $data['agreed_total_syp'] ?? null),
            'pickup_location' => $data['pickup_location'] ?? null,
            'currency' => $currency,
        ]);
        app(\App\Services\Telegram\TeamChannel::class)->customerAdded($basket, $pr, $request->user());

        // نرجّع الزبونة المضافة حتى تبقى الواجهة عليها وتكمّل إضافة قطع لها بلا ما تفتح نموذجاً جديداً
        return response()->json($this->detail($basket) + [
            'added_customer' => ['id' => $customer->id, 'name' => $customer->name, 'phone' => $customer->phone],
        ], 201);
    }

    public function updateCustomer(Request $request, ProcurementBatch $basket, PurchaseRequest $purchaseRequest): JsonResponse
    {
        $data = $request->validate([
            'agreed_total_syp' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:1000000000'],
            'pickup_location' => ['sometimes', 'nullable', 'string', 'max:160'],
            // بيانات الزبونة نفسها وعملتها (تعديل من كرت الزبونة بالسلة)
            'name' => ['sometimes', 'string', 'min:2', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'currency' => ['sometimes', Rule::in(BasketService::CURRENCIES)],
        ], self::MESSAGES);

        if (array_key_exists('phone', $data) && $data['phone'] !== null) {
            $data['phone'] = preg_replace('/\D+/', '', $data['phone']) ?: null;
            if ($data['phone'] !== null) {
                $request->merge(['phone_digits' => $data['phone']]);
                $request->validate(
                    ['phone_digits' => [Rule::unique('users', 'phone')->ignore($purchaseRequest->customer_id)]],
                    ['phone_digits.unique' => 'هذا الرقم مسجّل لزبونة أخرى.'],
                );
            }
        }

        if (array_key_exists('agreed_total_syp', $data)) {
            $data['agreed_total_syp'] = $this->baskets->toSyp($basket, $purchaseRequest->currency ?? 'SYP', $data['agreed_total_syp']);
        }

        $this->baskets->setTerms($basket, $purchaseRequest, $data);

        if (array_intersect_key($data, ['name' => 1, 'phone' => 1]) && $purchaseRequest->customer) {
            $purchaseRequest->customer->update(array_intersect_key($data, ['name' => 1, 'phone' => 1]));
        }
        if (isset($data['currency'])) {
            $purchaseRequest->forceFill(['currency' => $data['currency']])->save();
        }

        return response()->json($this->detail($basket));
    }

    public function removeCustomer(ProcurementBatch $basket, PurchaseRequest $purchaseRequest): JsonResponse
    {
        $this->baskets->removeCustomer($basket, $purchaseRequest);

        return response()->json($this->detail($basket));
    }

    public function addItem(Request $request, ProcurementBatch $basket, PurchaseRequest $purchaseRequest): JsonResponse
    {
        $data = $request->validate(['price_syp' => ['nullable', 'required_without:image', 'numeric', 'min:0', 'max:1000000000']] + self::ITEM_RULES, self::MESSAGES);
        $data['image'] = $request->file('image');
        $data['price_syp'] = $this->baskets->toSyp($basket, $purchaseRequest->currency ?? 'SYP', $data['price_syp'] ?? null);

        $this->baskets->addItem($basket, $purchaseRequest, $data);

        return response()->json($this->detail($basket), 201);
    }

    public function updateItem(Request $request, ProcurementBatch $basket, PurchaseRequestItem $item): JsonResponse
    {
        $rules = collect(self::ITEM_RULES)->map(fn ($r) => array_map(fn ($x) => $x === 'required' ? 'sometimes' : $x, $r))->all();
        $data = $request->validate($rules, self::MESSAGES);
        if ($request->hasFile('image')) {
            $data['image'] = $request->file('image');
        }
        if (array_key_exists('price_syp', $data)) {
            $data['price_syp'] = $this->baskets->toSyp($basket, $item->purchaseRequest->currency ?? 'SYP', $data['price_syp']);
        }

        $this->baskets->updateItem($basket, $item, $data);

        return response()->json($this->detail($basket));
    }

    public function removeItem(ProcurementBatch $basket, PurchaseRequestItem $item): JsonResponse
    {
        $this->baskets->removeItem($basket, $item);

        return response()->json($this->detail($basket));
    }

    public function recordPayment(Request $request, ProcurementBatch $basket, PurchaseRequest $purchaseRequest): JsonResponse
    {
        $data = $request->validate([
            // المبلغ بعملة الزبونة (ليرة افتراضياً) — يُحوَّل لليرة قبل التسجيل
            'amount_syp' => ['required', 'numeric', 'min:0.01', 'max:1000000000'],
            'method' => ['required', Rule::in(['cash', 'sham_cash'])],
            'note' => ['nullable', 'string', 'max:500'],
        ], self::MESSAGES + ['method.in' => 'طريقة الدفع: نقداً أو شام كاش.']);

        $amountSyp = (int) $this->baskets->toSyp($basket, $purchaseRequest->currency ?? 'SYP', $data['amount_syp']);

        $this->baskets->recordPayment($basket, $purchaseRequest, $amountSyp, $data['method'], $data['note'] ?? null, $request->user());

        return response()->json($this->detail($basket), 201);
    }

    public function close(Request $request, ProcurementBatch $basket): JsonResponse
    {
        $result = $this->baskets->close($basket, $request->user());

        return response()->json($this->detail($result['basket']) + ['next_basket_id' => $result['next']->id]);
    }

    public function advanceStage(Request $request, ProcurementBatch $basket): JsonResponse
    {
        $data = $request->validate([
            'stage' => ['required', 'string', 'exists:shipment_stages,key'],
            'note' => ['nullable', 'string', 'max:255'],
            'happened_at' => ['nullable', 'date', 'before_or_equal:now'],
        ], ['stage.exists' => 'المرحلة غير معروفة.', 'happened_at.before_or_equal' => 'لا يمكن تسجيل مرحلة في المستقبل.']);

        $this->baskets->advanceStage(
            $basket, $data['stage'], $request->user(), $data['note'] ?? null,
            isset($data['happened_at']) ? Carbon::parse($data['happened_at']) : null,
        );

        return response()->json($this->detail($basket));
    }

    public function setEta(Request $request, ProcurementBatch $basket): JsonResponse
    {
        $data = $request->validate([
            'eta_from' => ['required', 'date'],
            'eta_to' => ['required', 'date', 'after_or_equal:eta_from'],
            'note' => ['required', 'string', 'max:255'],
        ], ['note.required' => 'اكتبي سبب تغيير الموعد — سيصل للزبائن.']);

        $this->baskets->setEta($basket, Carbon::parse($data['eta_from']), Carbon::parse($data['eta_to']), $data['note']);

        return response()->json($this->detail($basket));
    }

    /** بحث عن زبونة بالاسم أو الهاتف — لنافذة «إضافة زبونة». */
    public function searchCustomers(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q'));
        if (mb_strlen($q) < 2) {
            return response()->json(['data' => []]);
        }

        $digits = preg_replace('/\D+/', '', $q);
        $users = User::query()
            ->whereHas('role', fn ($r) => $r->where('name', 'customer'))
            ->where(function ($w) use ($q, $digits) {
                $w->where('name', 'like', "%{$q}%");
                if (strlen($digits) >= 3) {
                    $w->orWhere('phone', 'like', "%{$digits}%");
                }
            })
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name', 'phone']);

        return response()->json(['data' => $users]);
    }

    // ── تجهيز الرد ────────────────────────────────────

    /** GET /baskets/{basket}/export/sheet — ورقة الفرز PDF */
    public function exportSheet(ProcurementBatch $basket, BasketExport $export): BinaryFileResponse
    {
        return $this->download($export->sheet($basket));
    }

    /** GET /baskets/{basket}/export/labels?customer= — ليبلات الزبائن PDF (كلهن أو وحدة) */
    public function exportLabels(Request $request, ProcurementBatch $basket, BasketExport $export): BinaryFileResponse
    {
        $customer = $request->integer('customer') ?: null;

        return $this->download($export->labels($basket, $customer, ! $request->boolean('bw')));
    }

    /** GET /baskets/{basket}/export/receipts?customer= — وصل الزبونة (جوّا الطرد) */
    public function exportReceipts(Request $request, ProcurementBatch $basket, BasketExport $export): BinaryFileResponse
    {
        return $this->download($export->receipts($basket, $request->integer('customer') ?: null, false, ! $request->boolean('bw')));
    }

    /** GET /baskets/{basket}/export/parcels?customer= — ليبل الشحن + الوصل لكل زبونة */
    public function exportParcels(Request $request, ProcurementBatch $basket, BasketExport $export): BinaryFileResponse
    {
        return $this->download($export->receipts($basket, $request->integer('customer') ?: null, true, ! $request->boolean('bw')));
    }

    private function download(array $file): BinaryFileResponse
    {
        BasketExport::cleanup();

        return response()->download($file['path'], $file['name'], ['Content-Type' => 'application/pdf'])->deleteFileAfterSend();
    }

    private function basketRow(ProcurementBatch $b, $stages): array
    {
        return [
            'id' => $b->id,
            'reference' => $b->reference,
            'title' => $b->title,
            'status' => $b->status,
            'status_label' => $b->statusLabel(),
            'is_open' => $b->isOpen(),
            'starts_at' => $b->starts_at?->toDateString(),
            'ends_at' => $b->ends_at?->toDateString(),
            'is_overdue' => $b->isOpen() && $b->ends_at && $b->ends_at->lt(today()),
            'stage' => $b->stage,
            'stage_label' => $b->stage ? ($stages[$b->stage] ?? $b->stage) : null,
            'eta_from' => $b->eta_from?->toDateString(),
            'eta_to' => $b->eta_to?->toDateString(),
            'eta_note' => $b->eta_note,
            'closed_at' => $b->closed_at?->toIso8601String(),
            'archived_at' => $b->archived_at?->toIso8601String(),
            'profit_syp' => $b->profit_syp,
        ];
    }

    private function detail(ProcurementBatch $basket): array
    {
        $basket = $basket->fresh(['purchaseRequests.items', 'purchaseRequests.customer', 'purchaseRequests.payments', 'stageEvents.stage', 'stageEvents.user', 'closer']);
        $stagesAll = ShipmentStage::active()->get();
        $calc = $this->calculator->calculate($basket);

        $customers = $basket->purchaseRequests
            ->filter(fn (PurchaseRequest $pr) => isset($calc['customers'][$pr->id]))
            ->map(function (PurchaseRequest $pr) use ($calc, $basket) {
                $c = $calc['customers'][$pr->id];

                return [
                    'id' => $pr->id,
                    'status' => $pr->status,
                    'customer' => ['id' => $pr->customer?->id, 'name' => $pr->customer?->name, 'phone' => $pr->customer?->phone],
                    'note' => $pr->admin_notes,
                    'currency' => $pr->currency ?? 'SYP',
                    // ما عليها/دفعته/باقيها بعملتها (للعرض فقط؛ الحساب الأساسي بالليرة)
                    'in_currency' => ($pr->currency ?? 'SYP') === 'SYP' ? null : [
                        'due' => $this->baskets->fromSyp($basket, $pr->currency, $c['due_syp']),
                        'paid' => $this->baskets->fromSyp($basket, $pr->currency, $c['paid_syp']),
                        'balance' => $this->baskets->fromSyp($basket, $pr->currency, $c['balance_syp']),
                        'agreed_total' => $pr->agreed_total_syp !== null ? $this->baskets->fromSyp($basket, $pr->currency, (float) $pr->agreed_total_syp) : null,
                    ],
                    'agreed_total_syp' => $pr->agreed_total_syp !== null ? (int) round((float) $pr->agreed_total_syp) : null,
                    'pickup_location' => $pr->pickup_location,
                    'pieces' => $c['pieces'],
                    'total_aed' => $c['total_aed'],
                    'due_syp' => $c['due_syp'],
                    'paid_syp' => $c['paid_syp'],
                    'pending_syp' => $c['pending_syp'],
                    'balance_syp' => $c['balance_syp'],
                    'deposit_required_syp' => $c['deposit_required_syp'],
                    'unpriced_items' => $c['unpriced_items'],
                    'items' => $pr->items->map(fn (PurchaseRequestItem $i) => [
                        'id' => $i->id,
                        'product_name' => $i->product_name,
                        'image_url' => $i->image_path ? asset('storage/'.$i->image_path) : null,
                        'size' => $i->size,
                        'color' => $i->color,
                        'kind' => $i->kind,
                        'quantity' => $i->quantity,
                        'price_syp' => $i->price_syp !== null ? (int) round((float) $i->price_syp) : null,
                        'price_aed' => $i->price_aed !== null ? (float) $i->price_aed : null,
                        // سعر القطعة بعملة الزبونة (للتعديل) — null لو ليرة أو بلا سعر
                        'price_in_currency' => ($pr->currency ?? 'SYP') !== 'SYP' && $i->price_syp !== null ? $this->baskets->fromSyp($basket, $pr->currency, (float) $i->price_syp) : null,
                        'sort_status' => $i->sort_status,
                    ] + ($c['lines'][$i->id] ?? []))->values(),
                    'payments' => $pr->payments->sortByDesc('id')->map(fn ($p) => [
                        'id' => $p->id,
                        'amount_syp' => (int) round((float) $p->amount_syp),
                        'method' => $p->method,
                        'status' => $p->status,
                        'note' => $p->admin_notes ?? $p->customer_notes,
                        'at' => ($p->confirmed_at ?? $p->submitted_at ?? $p->created_at)?->toIso8601String(),
                    ])->values(),
                ];
            })
            ->sortBy(fn ($c) => $c['customer']['name'])
            ->values();

        $done = $basket->stageEvents->pluck('stage.key')->filter()->all();

        return [
            'basket' => $this->basketRow($basket, $stagesAll->pluck('name', 'key')) + [
                'exchange_rate' => (float) $basket->exchange_rate,
                'product_fee_syp' => (float) $basket->product_fee_syp,
                'accessory_fee_syp' => (float) $basket->accessory_fee_syp,
                'notes' => $basket->notes,
                'closed_by' => $basket->closer?->name,
            ],
            'summary' => $calc['summary'],
            'customers' => $customers,
            'stages' => $stagesAll->map(fn (ShipmentStage $s) => [
                'key' => $s->key,
                'name' => $s->name,
                'default_days' => $s->default_days,
                'done' => in_array($s->key, $done, true),
            ])->values(),
            'events' => $basket->stageEvents->map(fn ($e) => [
                'stage' => $e->stage?->key,
                'name' => $e->stage?->name,
                'at' => $e->happened_at?->toIso8601String(),
                'note' => $e->note,
                'by' => $e->user?->name,
                'notified' => $e->notified_count,
            ])->values(),
        ];
    }
}
